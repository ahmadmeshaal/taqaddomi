# Admin Two-Factor Authentication — Enrollment, Recovery & Security

This document describes the complete Two-Factor Authentication system for administrative accounts in the Taqaddomi platform, including enrollment procedures, recovery mechanisms, API endpoints, and security controls.

---

## Table of Contents

1. [Overview](#overview)
2. [TOTP Configuration](#totp-configuration)
3. [Enrollment Architecture](#enrollment-architecture)
4. [Super Admin Enrollment](#super-admin-enrollment)
5. [Ordinary Admin Enrollment](#ordinary-admin-enrollment)
6. [Emergency Recovery](#emergency-recovery)
7. [Recovery Codes](#recovery-codes)
8. [API Endpoints](#api-endpoints)
9. [TOTP Replay Prevention](#totp-replay-prevention)
10. [Session Invalidation](#session-invalidation)
11. [Rate Limiting](#rate-limiting)
12. [Security Events & Audit Logging](#security-events--audit-logging)
13. [Postman Testing](#postman-testing)
14. [Automated Tests](#automated-tests)

---

## Overview

Two-Factor Authentication is **mandatory** for all administrative accounts (both Super Admin and ordinary Admin). The authentication flow is:

```
Email + Password
       ↓
Pending Authentication (5 min)
       ↓
TOTP or Unused Recovery Code
       ↓
Fully Authenticated Administrative Session
```

**Key Security Rules:**
- Password verification alone never grants administrative access
- Administrators cannot permanently disable 2FA
- TOTP secrets are encrypted at rest using Laravel's encrypted cast
- Recovery codes are individually hashed with bcrypt
- TOTP time steps cannot be reused (replay prevention)
- Recovery codes are single-use
- No trusted-device exemptions, no Remember Me functionality
- No bypass for Super Admin or local development

---

## TOTP Configuration

| Parameter | Value |
|-----------|-------|
| Algorithm | SHA-1 TOTP (Google Authenticator compatible) |
| Code Length | 6 digits |
| Time Step | 30 seconds |
| Secret Length | 32 Base32 characters |
| Allowed Time Window | 1 adjacent time step (±30 seconds) |
| Recovery Codes | 10 per set |
| Recovery Code Format | 20 hexadecimal characters (80 bits entropy) |
| Pending Login Lifetime | 5 minutes |
| Verification Attempts | 5 per 15 minutes |
| Administrative Idle Timeout | 30 minutes |
| Administrative Absolute Timeout | 8 hours |

---

## Enrollment Architecture

Enrollment is **separated from ordinary login** and must be performed through trusted interactive Artisan commands. No public enrollment or reset endpoints exist.

### Enrollment Situations Supported

1. **First-time Super Admin enrollment** — `php artisan admin:setup-super-2fa`
2. **First-time ordinary Admin enrollment** — `php artisan admin:setup-2fa`
3. **Emergency recovery** — `php artisan admin:reset-2fa`
4. **Recovery-code regeneration** — API endpoint for authenticated admins

---

## Super Admin Enrollment

### Command
```bash
php artisan admin:setup-super-2fa
```

### File
`app/Console/Commands/SetupSuperAdminTwoFactor.php`

### Flow

1. Finds the active Super Admin account
2. Rejects if 2FA is already enabled
3. Prompts for new password (12+ chars, mixed case, numbers, symbols, confirmed)
4. Validates password strength and difference from current
5. Generates cryptographically secure TOTP secret (32 Base32 chars)
6. Displays setup information:
   ```
   Issuer: Taqaddomi Admin
   Account: admin@example.com
   Key type: Time based
   Setup key: JBSWY3DPEHPK3PXP
   ```
7. Requests valid 6-digit TOTP code from authenticator
8. Generates 10 recovery codes (20 hex chars each)
9. Saves enrollment in database transaction:
   - Increments `admins.auth_version` (invalidates existing sessions)
   - Updates password
   - Creates `AdminTwoFactor` record with encrypted secret, hashed recovery codes, `confirmed_at`, `last_used_time_step`
   - Targets only this admin's sessions for invalidation
10. Records `admin_2fa_enabled` security event
11. Displays recovery codes **once**

### Security Improvements Over Previous Version

- ✅ Records successful enrollment security event
- ✅ Prevents concurrent enrollment attempts with row locking
- ✅ Rechecks account identity and eligibility before committing
- ✅ Handles unconfirmed/partial records safely (deletes before creating new)
- ✅ Failed enrollment does not replace valid credentials
- ✅ Failed TOTP verification does not save active secret
- ✅ Targeted session invalidation (only affected admin's sessions)
- ✅ Preserves existing Super Admin enrollment (no automatic re-run)

---

## Ordinary Admin Enrollment

### Command
```bash
php artisan admin:setup-2fa {email?}
```

### File
`app/Console/Commands/SetupAdminTwoFactor.php`

### Flow

1. Accepts target admin email as argument or prompts interactively
2. Finds the administrative account
3. Verifies account exists, is active, and has `admin` role (not `super_admin`)
4. Rejects if confirmed 2FA already exists
5. Requires trusted operator to confirm the intended account
6. Generates new TOTP secret
7. Prompts for administrator's new password securely
8. Validates password strength
9. Displays setup key for Google Authenticator
10. Requests valid TOTP code
11. Generates 10 recovery codes
12. Saves enrollment in transaction:
    - Increments `auth_version`
    - Updates password
    - Creates confirmed 2FA record
    - Targets only this admin's sessions for invalidation
13. Records `admin_2fa_enabled` security event with metadata
14. Displays recovery codes once for secure transfer to administrator

### Security Boundaries

- Command is for **trusted server operator** conducting controlled enrollment
- Does not grant ordinary admins shell access
- Password, secret, and recovery codes transferred through private procedure
- Not a remote self-service invitation system (future: Prompt 14)

---

## Emergency Recovery

### Command
```bash
php artisan admin:reset-2fa {email?}
```

### File
`app/Console/Commands/ResetAdminTwoFactor.php`

### When to Use

- Lost authenticator device
- Cannot access TOTP secret
- Exhausted/lost all recovery codes
- Suspected TOTP secret compromise

### Flow

1. Identifies target administrator (ordinary admin only — Super Admin requires separate procedure)
2. Requires explicit interactive confirmation
3. Requires recovery reason (logged)
4. Verifies account eligibility
5. Generates new TOTP secret
6. Requires securely entered new password
7. Verifies TOTP code from new secret
8. Generates new recovery code set
9. Acquires row locks on admin and 2FA records
10. Transactionally replaces secret, recovery hashes, sets `confirmed_at`, `last_used_time_step`
11. Increments `auth_version` (invalidates ALL old sessions)
12. Records `admin_2fa_reset` security event with metadata
13. Records `admin.2fa_reset` audit log (actor_id = null for CLI action)
13. Displays new recovery codes once

### Restrictions

- ❌ Does not disable 2FA permanently
- ❌ Does not delete Super Admin account
- ❌ Does not create another Super Admin
- ❌ Does not permit login without second factor
- ❌ No unauthenticated web-based reset endpoint
- ❌ No email-based reset links
- ❌ No hardcoded master recovery codes

---

## Recovery Codes

### Generation

```php
$recoveryCode = bin2hex(random_bytes(10)); // 20 hex chars, 80 bits entropy
$hash = Hash::make($recoveryCode); // bcrypt
```

10 distinct codes generated per set.

### Storage

Only bcrypt hashes stored in `admin_two_factor.recovery_code_hashes` (JSON array).

**Never stored in plaintext:**
- Database records
- Log files
- Audit logs
- Security events
- Cache
- Session payloads
- Postman collections
- Git commits

### Verification & Consumption

1. Iterate through stored hashes
2. `Hash::check($submittedCode, $hash)`
3. On match: remove that hash, reindex array, save
4. Record security event with `remaining_codes` count
5. Return success

### Single-Use Behavior

```
Initial: 10 codes
After 1st use: 9 codes
Consumed code reused: REJECTED
```

### Concurrency

- Row locking on admin and 2FA records
- Consistent lock acquisition order across all workflows
- Exactly one request succeeds if concurrent consumption attempted

### Empty Recovery Code Array

- TOTP authentication remains functional
- Recovery-code authentication fails safely
- No automatic regeneration
- Authenticated admin may request regeneration via API

---

## API Endpoints

### Base URL
```
/api/v1/admin
```

### Headers (all endpoints)
```
Accept: application/json
Content-Type: application/json
X-CSRF-TOKEN: <current_csrf_token>
Cookie: taqaddomi_admin_session=<session_id>
```

---

### 1. Verify Two-Factor Authentication (Existing — Prompt 09)

```
POST /api/v1/admin/auth/2fa/verify
```

**Request:**
```json
{ "code": "012345" }        // TOTP (6 digits)
{ "code": "0123456789abcdef0123" }  // Recovery code (20 hex chars)
```

**Validation:**
```php
'code' => ['required', 'string', 'regex:/^(?:[0-9]{6}|[a-fA-F0-9]{20})$/']
```

**Preconditions:**
- Valid CSRF token
- Pending authentication exists (`admin_pending` session)
- Pending not expired (5 min)
- Pending `auth_version` matches current admin `auth_version`
- Target admin active
- TOTP enrollment confirmed
- Rate limit respected (5/15min per admin)

**Success Response (200):**
```json
{
  "success": true,
  "message": "Login successful.",
  "data": {
    "authenticated": true,
    "admin": {
      "id": 1,
      "full_name": "Admin User",
      "username": "admin_user",
      "email": "admin@example.com",
      "role": "admin"
    },
    "csrf_token": "NEW_CSRF_TOKEN",
    "recovery_codes_low": true  // Only if recovery code used and ≤2 remaining
  }
}
```

**Session After Success:**
```
admin_authenticated_at: now()
admin_expires_at: now() + 8 hours
admin_auth_version: admin.auth_version
admin_reauthenticated_at: now()
```

**Failure Responses:**
| Situation | HTTP | Code |
|-----------|------|------|
| Invalid format | 422 | VALIDATION_ERROR |
| Invalid code | 401 | INVALID_AUTHENTICATION_CODE |
| Expired pending | 401 | AUTHENTICATION_SESSION_EXPIRED |
| Auth version mismatch | 401 | AUTHENTICATION_SESSION_INVALIDATED |
| Inactive admin | 401 | UNAUTHENTICATED |
| Already authenticated | 409 | CONFLICT |
| Invalid CSRF | 419 | CSRF_TOKEN_MISMATCH |
| Rate limit | 429 | TOO_MANY_REQUESTS |

---

### 2. Two-Factor Status (NEW)

```
GET /api/v1/admin/auth/2fa/status
```

**Authentication:** Full admin authentication required (`admin.auth` middleware)

**Success Response (200):**
```json
{
  "success": true,
  "data": {
    "enabled": true,
    "mandatory": true,
    "confirmed_at": "2026-12-05T12:00:00Z",
    "recovery_codes_remaining": 7,
    "recovery_codes_low": false
  }
}
```

**Headers:**
```
Cache-Control: no-store
```

**Low-code threshold:** ≤ 2 remaining codes

**Security:** Never returns `encrypted_secret`, `recovery_code_hashes`, `last_used_time_step`, or plaintext codes.

---

### 3. Regenerate Recovery Codes (NEW)

```
POST /api/v1/admin/auth/2fa/recovery-codes/regenerate
```

**Authorization Requirements:**
- Full admin authentication
- Active account
- Confirmed TOTP enrollment
- **Recent reauthentication** (within 5 minutes via `/auth/reauth`)
- Valid CSRF token
- Rate limit: 3 per 24 hours per admin

**Request Body:** Empty (reauth provides authorization)

**Processing Flow:**
1. Verify recent reauthentication (`admin_reauthenticated_at` within 300 seconds)
2. Consume reauth (prevent reuse)
3. Verify account status and enrollment
4. Apply rate limiting
5. Acquire row locks
6. Recheck security state
7. Generate 10 new unique recovery codes
8. Hash all codes
9. Replace entire previous hash array
10. Increment `auth_version`
11. Record `admin_recovery_codes_regenerated` security event
12. Record `admin.recovery_codes_regenerated` audit log
13. Return new plaintext codes **once**

**Success Response (200):**
```json
{
  "success": true,
  "message": "Recovery codes regenerated successfully.",
  "data": {
    "recovery_codes": [
      "a1b2c3d4e5f678901234",
      "b2c3d4e5f678901234a5",
      ...
    ],
    "recovery_codes_remaining": 10
  }
}
```

**Headers:**
```
Cache-Control: no-store, private
```

**Failure Responses:**
| Situation | HTTP | Code |
|-----------|------|------|
| Not authenticated | 401 | UNAUTHENTICATED |
| No recent reauth | 403 | REAUTHENTICATION_REQUIRED |
| 2FA not configured | 403 | TOTP_NOT_CONFIGURED |
| Rate limited | 429 | TOO_MANY_REQUESTS |

**Note:** Previous recovery codes become invalid immediately. TOTP secret unchanged.

---

## TOTP Replay Prevention

### Implementation

```php
$timeStep = $google2fa->verifyKeyNewer(
    $twoFactor->encrypted_secret,
    $code,
    $twoFactor->last_used_time_step,  // Previously accepted time step
    1                                  // Allowed window (±1 step)
);
```

### Behavior

- **Rejects:** Same time step, older time steps
- **Accepts:** Current time step, ±1 adjacent step (clock tolerance)
- **On success:** Updates `last_used_time_step` in same transaction
- **On failure:** Does not update `last_used_time_step`

### Example

```
Time step 100 accepted → last_used_time_step = 100
Same code (step 100) submitted → REJECTED
Code from step 99 → REJECTED (older)
Code from step 101 → ACCEPTED (adjacent, within window)
```

### Applies To

- Login 2FA verification
- Reauthentication
- Enrollment confirmation
- Emergency recovery confirmation

---

## Session Invalidation

### Mechanism: `admins.auth_version`

Added via migration `2026_12_05_090921_add_auth_version_to_admins_table.php`:

```sql
ALTER TABLE admins ADD COLUMN auth_version BIGINT UNSIGNED DEFAULT 1;
```

### Binding

**Pending Authentication Session:**
```php
'admin_pending' => [
    'admin_id' => $admin->id,
    'expires_at' => now()->addMinutes(5)->timestamp,
    'auth_version' => $admin->auth_version,  // Captured at login
]
```

**Fully Authenticated Session:**
```php
$request->session()->put([
    'admin_authenticated_at' => now()->timestamp,
    'admin_expires_at' => now()->addHours(8)->timestamp,
    'admin_auth_version' => $admin->auth_version,  // Captured at 2FA success
]);
```

### Validation

**Middleware (`EnsureAdminAuthenticated`):**
```php
$valid = $admin && $admin->isActive() && ...
    && $sessionAuthVersion === $admin->auth_version;
```

**2FA Verification Controller:**
```php
if ($pending['auth_version'] !== $admin->auth_version) {
    // Reject stale pending session
}
```

### Increment Triggers

| Operation | Auth Version Incremented |
|-----------|-------------------------|
| First-time enrollment | ✅ |
| Recovery-code regeneration | ✅ |
| Emergency 2FA reset | ✅ |
| Password change (via reset) | ✅ |

### Invalidation Scope

- **Targeted:** Only affected admin's sessions invalidated
- **Pending sessions:** Also invalidated via `auth_version` mismatch
- **Other admins:** Unaffected
- **Regular users:** Unaffected (separate guard/table)

---

## Rate Limiting

| Limiter | Key | Limit | Window | Applied To |
|---------|-----|-------|--------|------------|
| `admin-login` | IP+email hash | 5 | 15 min | Login attempts |
| `admin-2fa` | admin_id | 5 | 15 min | 2FA verification |
| `admin-reauth` | admin_id | 5 | 15 min | Reauthentication |
| `admin-recovery-regeneration` | admin_id | 3 | 24 hours | Recovery code regeneration |
| `admin-routes` | IP | 20 | 15 min | All admin routes |

**Headers on 429:**
```
Retry-After: <seconds>
X-RateLimit-Limit: <limit>
X-RateLimit-Remaining: 0
```

---

## Security Events & Audit Logging

### Security Events (`security_events` table)

| Event Type | Trigger | Metadata |
|------------|---------|----------|
| `admin_2fa_enabled` | Successful enrollment | `method`: "cli_enrollment" |
| `admin_2fa_failed` | Invalid 2FA/recovery code | `method`: "totp" or "recovery_code" |
| `admin_login_success` | Full authentication | `method`: "totp" or "recovery_code" |
| `admin_recovery_code_used` | Recovery code consumed | `remaining_codes`: <count> |
| `admin_recovery_codes_regenerated` | API regeneration | `remaining_codes`: 10 |
| `admin_2fa_reset` | Emergency reset | `method`: "trusted_cli_recovery", `previous_sessions_invalidated`: true, `reason`: <reason> |
| `admin_session_revoked` | Session invalidated | (future: Prompt 11) |
| `admin_reauth_success` | Reauthentication | `method`: "totp" or "recovery_code" |
| `admin_reauth_failed` | Failed reauth | — |

### Audit Logs (`audit_logs` table)

| Action | Actor | Target | Before/After |
|--------|-------|--------|--------------|
| `admin.2fa_enrolled` | CLI operator | admin | 2FA state change |
| `admin.2fa_reset` | null (CLI) | admin | Full credential rotation |
| `admin.recovery_codes_regenerated` | Authenticated admin | admin | Recovery code set replaced |

### Never Logged

```
password, password_hash, TOTP code, TOTP secret,
recovery_code, recovery_code_hashes, CSRF token,
raw session ID, session payload, APP_KEY
```

---

## Postman Testing

### Collection
`docs/backend/postman/taqaddomi-admin-auth.postman_collection.json`

### Variables
```
base_url: http://localhost/api/v1/admin
admin_email: (test admin email)
admin_password: (test admin password)
csrf_token: (auto-extracted)
totp_code: (from authenticator)
recovery_code: (from generated set)
```

### Test Scenarios

| # | Test | Expected |
|---|------|----------|
| 1 | Password Login | 200, `authenticated=false`, `two_factor_required=true` |
| 2 | Protected Access Before 2FA | 401 Unauthorized |
| 3 | Valid TOTP Verification | 200, `authenticated=true` |
| 4 | Get 2FA Status | 200, `enabled=true`, `mandatory=true` |
| 5 | Reauthenticate | 200, `reauthenticated=true` |
| 6 | Regenerate Recovery Codes | 200, 10 new codes |
| 7 | Recovery Code Login | 200, `authenticated=true` |
| 8 | Recovery Code Reuse | 401 Unauthorized |
| 9 | Regeneration Without Reauth | 403 Forbidden |
| 10 | Stale Auth After Reset | Both old sessions rejected |

**Note:** Use isolated test accounts. Do not regenerate project owner's real recovery codes.

---

## Authorization and recent verification

The [administrative authorization guide](03-admin-authorization-security.md) documents the final permission matrix and session management routes. A database-backed reauthentication timestamp is bound to the current session and credential generation. Recovery-code regeneration enforces the permission and consumes fresh proof inside the same transaction as code rotation, session invalidation, and audit logging.

## Automated Tests

From the backend directory, run the suite with `php artisan test`. The default suite needs `pdo_sqlite`. Tests create and use `storage/testing.sqlite` with database-backed cache and sessions. The administrative middleware writes to `admin_sessions` and regular web requests write to `sessions`.

HTTP tests use `AdminAuthTestCase` to forward the encrypted session cookie from a preceding response. Each independent client starts with an empty cookie set. After password verification, pass the pending cookie to the 2FA endpoint. After successful 2FA, pass the replacement cookie to protected routes. Logout rotates the administrative cookie and CSRF token and invalidates the previous session ID.

The suite checks cookie encryption, guard and table isolation, session persistence, idle and absolute expiration, logout, reauthentication, recovery-code reuse and TOTP replay across clients. It also checks that credential reset and recovery-code rotation invalidate pending and authenticated sessions via `auth_version`. Reauthentication verifies the password before consuming a second factor. Enrollment records the time step consumed by confirmation.

### MariaDB integration

Create an empty `taqaddomi_testing` schema on a dedicated local MariaDB instance listening on a separate port. Enable PHP's `pdo_mysql` extension. The test case reads the following settings only during the test run. For example, in PowerShell:

```powershell
$env:TAQADDOMI_TEST_MARIADB_PORT = '33317'
$env:TAQADDOMI_TEST_MARIADB_USER = 'test_user'
php artisan test --filter=AdminMariaDbConcurrencyTest
php artisan test
```

Set `TAQADDOMI_TEST_MARIADB_PASSWORD` in the test shell if required. The suite can rebuild the dedicated schema. The concurrency test holds real InnoDB row locks in one transaction while a second connection tries to acquire them. It verifies lock timeouts for recovery-code and TOTP verification, replay rejection after commit, and credential-reset serialization. The SQLite run skips this test and the MariaDB-dependent demo and domain-model tests.

---

## Existing Credentials Preservation

- Project owner's Super Admin account **not modified** during development
- Existing Google Authenticator enrollment remains functional
- Existing recovery codes remain valid
- No automatic re-enrollment or credential rotation

---

## Remaining Limitations

1. **Remote recovery requires independent identity verification** — Prompt 14 adds invitations for new ordinary administrators; the remote recovery API remains closed. See the [administrator management guide](../admin/03-administrators-management.md).
2. **No QR code generation** — Manual setup key entry only
3. **Pending session targeting** — Sessions without `user_id` cannot be targeted by admin_id; `auth_version` check handles rejection on next request

---

## Deferred to Future Prompts

| Feature | Prompt |
|---------|--------|
| Administrative role authorization | 11 |
| Fixed role permissions | 11 |
| Super Admin middleware | 11 |
| Recent reauthentication middleware | 11 |
| Session management & revocation | 11 |
| Admin management CRUD | 14 |
| Dynamic permission systems | 14 |
| Secure remote onboarding | 14 |

---

*Generated for Taqaddomi Platform — Admin Two-Factor Authentication v1*
