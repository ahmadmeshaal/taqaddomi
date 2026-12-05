# Admin Authentication REST API

This document describes the complete Admin Authentication REST API for the Taqaddomi platform. The API provides secure authentication for administrative users with support for two-factor authentication (TOTP and recovery codes), session management, and reauthentication for sensitive operations.

## Table of Contents

1. [Overview](#overview)
2. [Authentication States](#authentication-states)
3. [Session Configuration](#session-configuration)
4. [Rate Limiting](#rate-limiting)
5. [Security Events](#security-events)
6. [API Endpoints](#api-endpoints)
7. [Error Responses](#error-responses)
8. [Implementation Details](#implementation-details)

---

## Overview

The Admin Authentication API uses **cookie-based sessions** with a separate session store (`admin_sessions` table) and cookie name (`taqaddomi_admin_session`) to ensure complete isolation from regular user sessions (`web` guard, `sessions` table, `taqaddomi_session` cookie).

### Key Features

- **Separate Guards**: `admin` guard with `admins` provider vs `web` guard with `users` provider
- **Database Sessions**: Persistent sessions stored in `admin_sessions` table
- **CSRF Protection**: Double-submit cookie pattern with token rotation on auth state changes
- **Two-Factor Authentication**: TOTP (Google Authenticator compatible) + single-use recovery codes
- **Three Authentication States**: Guest → Pending (5 min) → Authenticated (8 hours absolute, 30 min idle)
- **Reauthentication**: Required for sensitive operations, does not extend absolute session expiration

### Base URL

```
/api/v1/admin
```

### Content Type

```
Content-Type: application/json
Accept: application/json
```

### Cookie Requirements

All endpoints require the `taqaddomi_admin_session` cookie to be sent with requests. The CSRF token must be included in the `X-CSRF-TOKEN` header for state-changing requests (POST, PUT, PATCH, DELETE).

---

## Authentication States

### 1. Guest (Unauthenticated)
- No valid admin session
- Can only access: `GET /csrf-token`, `POST /auth/login`

### 2. Pending (After Password Verification)
- Valid credentials provided, 2FA not yet verified
- Session contains: `admin_pending_auth` = true, `admin_pending_expires_at` (5 minutes)
- Can only access: `POST /auth/2fa/verify`, `POST /auth/logout`
- **Cannot access**: `/auth/me`, `/auth/reauth`, or any protected admin routes

### 3. Authenticated (Full Access)
- Password + 2FA verified
- Session contains: `admin_authenticated_at`, `admin_expires_at` (8 hours absolute), `admin_reauthenticated_at` (optional)
- Can access all admin API endpoints

---

## Session Configuration

| Setting | Value | Description |
|---------|-------|-------------|
| Driver | `database` | Persistent sessions in `admin_sessions` table |
| Cookie Name | `taqaddomi_admin_session` | Isolated from user sessions |
| Cookie Path | `/api/v1/admin` | Scoped to admin API |
| Lifetime | 30 minutes | Idle timeout (absolute: 8 hours) |
| Expire on Close | `true` | Session expires when browser closes |
| HTTP Only | `true` | Prevents XSS access |
| Secure | `true` (production) | HTTPS only in production |
| SameSite | `lax` | CSRF protection |
| Encrypt | `true` | Encrypted session payload |

---

## Rate Limiting

| Limiter | Key | Limit | Window | Applied To |
|---------|-----|-------|--------|------------|
| `admin-auth` | IP | 5 attempts | 15 minutes | Login, 2FA verify, Reauth |
| `admin-2fa` | IP | 5 attempts | 15 minutes | 2FA verification specifically |
| `admin-reauth` | IP | 5 attempts | 15 minutes | Reauthentication |
| `admin-routes` | IP | 20 requests | 15 minutes | All admin API routes |

Rate limit headers included in responses:
- `X-RateLimit-Limit`
- `X-RateLimit-Remaining`
- `Retry-After` (on 429)

---

## Security Events

All authentication events are logged via `AuthenticationEvents` service:

| Event | Description |
|-------|-------------|
| `admin_login_failed` | Invalid credentials provided |
| `admin_password_verified` | Password correct, entering pending state |
| `admin_2fa_failed` | Invalid TOTP or recovery code |
| `admin_login_success` | Full authentication completed |
| `admin_logout` | Administrator logged out |
| `admin_reauth_failed` | Reauthentication failed |
| `admin_reauth_success` | Reauthentication successful |

Each event includes: admin ID (if applicable), IP address, user agent, timestamp, and relevant metadata.

---

## API Endpoints

### 1. Get CSRF Token

**GET** `/api/v1/admin/csrf-token`

Returns a CSRF token for subsequent requests. Must be called before any state-changing request.

#### Response

```json
{
  "success": true,
  "data": {
    "csrf_token": "base64-encoded-token"
  }
}
```

#### Headers

```
Set-Cookie: taqaddomi_admin_session=...; Path=/api/v1/admin; HttpOnly; Secure; SameSite=Lax
```

#### Notes

- Creates a new guest session if none exists
- Token rotates on every call
- No authentication required

---

### 2. Administrator Login

**POST** `/api/v1/admin/auth/login`

Initiates authentication by verifying email and password. On success, enters **Pending** state requiring 2FA verification.

#### Request Body

```json
{
  "email": "admin@example.com",
  "password": "secure-password"
}
```

#### Validation Rules

| Field | Rules |
|-------|-------|
| email | required, email, max:255, exists:admins,email |
| password | required, string, min:8, max:72 |

#### Success Response (200)

```json
{
  "success": true,
  "data": {
    "message": "Password verified. Two-factor authentication required.",
    "requires_2fa": true,
    "csrf_token": "new-rotated-token",
    "pending_expires_at": "2026-12-05T10:05:00Z"
  }
}
```

#### Error Responses

| Status | Code | Message |
|--------|------|---------|
| 422 | VALIDATION_ERROR | Validation failed |
| 429 | TOO_MANY_ATTEMPTS | Too many login attempts. Try again in X minutes. |
| 401 | INVALID_CREDENTIALS | Invalid credentials. |
| 403 | ACCOUNT_INACTIVE | This administrator account has been deactivated. |

#### Session State After Success

```
admin_pending_auth: true
admin_pending_expires_at: now() + 5 minutes
admin_pending_admin_id: <admin_id>
```

#### Security

- Logs `admin_login_failed` on invalid credentials
- Logs `admin_password_verified` on success
- Rate limited by `admin-auth` (5/15min per IP)
- Session regenerated (new CSRF token)

---

### 3. Verify Two-Factor Authentication

**POST** `/api/v1/admin/auth/2fa/verify`

Completes authentication by verifying TOTP code or recovery code. Must be called while in **Pending** state.

#### Request Body

```json
{
  "code": "123456"
}
```

#### Validation Rules

| Field | Rules |
|-------|-------|
| code | required, string, size:6 (TOTP) or size:10 (recovery code format) |

#### Success Response (200)

```json
{
  "success": true,
  "data": {
    "message": "Authentication successful.",
    "admin": {
      "id": 1,
      "name": "Admin User",
      "email": "admin@example.com",
      "is_super_admin": false,
      "last_login_at": "2026-12-05T10:00:00Z"
    },
    "csrf_token": "new-rotated-token"
  }
}
```

#### Error Responses

| Status | Code | Message |
|--------|------|---------|
| 422 | VALIDATION_ERROR | Validation failed |
| 429 | TOO_MANY_ATTEMPTS | Too many 2FA attempts. Try again in X minutes. |
| 401 | NO_PENDING_AUTH | No pending authentication. Please login first. |
| 401 | PENDING_AUTH_EXPIRED | Pending authentication expired. Please login again. |
| 401 | INVALID_2FA_CODE | Invalid two-factor authentication code. |
| 403 | ACCOUNT_INACTIVE | This administrator account has been deactivated. |
| 403 | TOTP_NOT_CONFIGURED | Two-factor authentication not configured for this account. |

#### Session State After Success

```
admin_pending_auth: null (removed)
admin_authenticated_at: now()
admin_expires_at: now() + 8 hours
admin_reauthenticated_at: now()
```

#### Security

- TOTP verified with replay protection (`last_used_time_step`)
- Recovery codes: single-use, hashed storage, consumed on use
- Logs `admin_2fa_failed` on invalid code
- Logs `admin_login_success` on success
- Updates `last_login_at` on Admin model
- Rate limited by `admin-2fa` (5/15min per IP)
- Session regenerated (new CSRF token)

---

### 4. Get Current Administrator

**GET** `/api/v1/admin/auth/me`

Returns the currently authenticated administrator's safe profile data. Requires **Authenticated** state.

#### Response (200)

```json
{
  "success": true,
  "data": {
    "admin": {
      "id": 1,
      "name": "Admin User",
      "email": "admin@example.com",
      "is_super_admin": false,
      "is_active": true,
      "last_login_at": "2026-12-05T10:00:00Z",
      "created_at": "2026-01-15T08:30:00Z",
      "updated_at": "2026-12-05T10:00:00Z"
    },
    "session": {
      "authenticated_at": "2026-12-05T10:00:00Z",
      "expires_at": "2026-12-05T18:00:00Z",
      "reauthenticated_at": "2026-12-05T10:00:00Z"
    }
  }
}
```

#### Error Responses

| Status | Code | Message |
|--------|------|---------|
| 401 | UNAUTHENTICATED | Unauthenticated. |

#### Excluded Fields (Never Serialized)

- `password`
- `remember_token`
- `two_factor_secret` (encrypted)
- `recovery_code_hashes`
- Any pivot/relationship data

---

### 5. Administrator Logout

**POST** `/api/v1/admin/auth/logout`

Terminates the current administrative session completely.

#### Request Body

Empty (CSRF token in header only)

#### Success Response (200)

```json
{
  "success": true,
  "data": {
    "message": "Logged out successfully.",
    "csrf_token": "new-rotated-token"
  }
}
```

#### Error Responses

| Status | Code | Message |
|--------|------|---------|
| 401 | UNAUTHENTICATED | Unauthenticated. |

#### Session Cleanup

- Removes: `admin_authenticated_at`, `admin_expires_at`, `admin_reauthenticated_at`, `admin_pending_auth`, `admin_pending_expires_at`, `admin_pending_admin_id`
- Destroys session on server
- Deletes session cookie client-side
- Regenerates session (new CSRF token for next visit)

#### Security

- Logs `admin_logout` event
- Does not affect regular user sessions (`web` guard)
- Other admin sessions remain unaffected

---

### 6. Reauthentication

**POST** `/api/v1/admin/auth/reauth`

Verifies administrator identity for sensitive operations (password changes, permission modifications, etc.). Requires **Authenticated** state.

#### Request Body

```json
{
  "password": "current-password",
  "code": "123456"
}
```

#### Validation Rules

| Field | Rules |
|-------|-------|
| password | required, string, current_password:admin |
| code | required, string, size:6 (TOTP) or size:10 (recovery code format) |

#### Success Response (200)

```json
{
  "success": true,
  "data": {
    "message": "Reauthentication successful.",
    "reauthenticated_at": "2026-12-05T10:30:00Z",
    "csrf_token": "new-rotated-token"
  }
}
```

#### Error Responses

| Status | Code | Message |
|--------|------|---------|
| 422 | VALIDATION_ERROR | Validation failed |
| 429 | TOO_MANY_ATTEMPTS | Too many reauthentication attempts. Try again in X minutes. |
| 401 | UNAUTHENTICATED | Unauthenticated. |
| 401 | INVALID_CREDENTIALS | Invalid credentials. |
| 403 | ACCOUNT_INACTIVE | This administrator account has been deactivated. |
| 403 | TOTP_NOT_CONFIGURED | Two-factor authentication not configured for this account. |

#### Session Updates

- Updates `admin_reauthenticated_at` to current timestamp
- **Does NOT extend** `admin_expires_at` (absolute 8-hour limit unchanged)
- Regenerates session (new CSRF token)

#### Security

- Logs `admin_reauth_failed` on failure
- Logs `admin_reauth_success` on success
- Rate limited by `admin-reauth` (5/15min per IP)
- `admin_id` cannot be passed in request (derived from session)

---

## Error Responses

All error responses follow a consistent format:

```json
{
  "success": false,
  "error": {
    "code": "ERROR_CODE",
    "message": "Human-readable error message",
    "details": {}  // Optional validation errors or metadata
  }
}
```

### Common Error Codes

| Code | HTTP Status | Description |
|------|-------------|-------------|
| VALIDATION_ERROR | 422 | Request validation failed |
| UNAUTHENTICATED | 401 | No valid authentication |
| INVALID_CREDENTIALS | 401 | Wrong password/email |
| INVALID_2FA_CODE | 401 | Wrong TOTP/recovery code |
| NO_PENDING_AUTH | 401 | Login required first |
| PENDING_AUTH_EXPIRED | 401 | 5-minute window expired |
| ACCOUNT_INACTIVE | 403 | Admin account disabled |
| TOTP_NOT_CONFIGURED | 403 | 2FA not set up |
| TOO_MANY_ATTEMPTS | 429 | Rate limit exceeded |
| SESSION_EXPIRED | 401 | Absolute/idle timeout reached |

### Validation Error Details

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The given data was invalid.",
    "details": {
      "email": ["The email field is required."],
      "password": ["The password field is required."]
    }
  }
}
```

---

## Implementation Details

### Controllers

| Controller | Methods |
|------------|---------|
| `AuthController` | `csrfToken()`, `login()`, `me()`, `logout()`, `reauthenticate()` |
| `TwoFactorController` | `verify()` |

### Middleware

| Middleware | Purpose |
|------------|---------|
| `ConfigureAdminSession` | Sets up admin session config (driver, table, cookie, lifetime) for `/api/v1/admin/*` routes |
| `EnsureAdminAuthenticated` | Validates admin authentication state (pending vs authenticated) |
| `throttle:admin-auth` | Rate limits auth endpoints |
| `throttle:admin-routes` | Rate limits all admin routes |

### Services

| Service | Responsibility |
|---------|----------------|
| `TwoFactorService` | TOTP verification (with replay protection), recovery code generation/verification |
| `AuthenticationThrottle` | Rate limiting helpers |
| `AuthenticationEvents` | Security event logging |

### Models

| Model | Key Features |
|-------|--------------|
| `Admin` | `is_active`, `is_super_admin`, `last_login_at`, hidden: `password`, `remember_token` |
| `AdminTwoFactor` | `encrypted_secret`, `confirmed_at`, `last_used_time_step`, `recovery_code_hashes` (array), fillable: `admin_id` |

### Database Tables

| Table | Purpose |
|-------|---------|
| `admins` | Administrator accounts |
| `admin_two_factors` | 2FA configuration per admin |
| `admin_sessions` | Admin session storage (separate from `sessions`) |
| `authentication_logs` | Security event audit trail |

### Route Definitions (routes/admin.php)

```php
// Public (guest access)
Route::get('/csrf-token', [AuthController::class, 'csrfToken']);
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:admin-auth');

// Pending auth state required
Route::post('/auth/2fa/verify', [TwoFactorController::class, 'verify'])
    ->middleware('throttle:admin-2fa');

// Authenticated state required
Route::middleware('admin.auth')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/reauth', [AuthController::class, 'reauthenticate'])
        ->middleware('throttle:admin-reauth');
});

// All admin routes
Route::middleware(['admin.session', 'throttle:admin-routes'])->group(function () {
    // ... other admin routes
});
```

---

## Testing

Run the test suite:

```bash
cd backend
./vendor/bin/phpunit --filter=Admin
```

### Test Coverage

| Test File | Coverage |
|-----------|----------|
| `AdminLoginTest` | Login validation, rate limiting, pending state creation |
| `AdminTwoFactorLoginTest` | TOTP verification, recovery codes, replay protection |
| `AdminMeTest` | Authenticated access, pending denial, sensitive field exclusion |
| `AdminLogoutTest` | Session destruction, cookie cleanup, isolation |
| `AdminReauthenticationTest` | Password+TOTP verification, rate limiting, timestamp updates |
| `AdminSessionIsolationTest` | Guard separation, cookie isolation, CSRF rotation, expiration |

---

## Postman Collection

A Postman collection is available at: `docs/backend/postman/taqaddomi-admin-auth.postman_collection.json`

### Import Instructions

1. Open Postman
2. Click **Import**
3. Select the JSON file
4. Set environment variables:
   - `base_url`: `http://localhost/api/v1/admin` (or your domain)
   - `csrf_token`: (auto-populated from responses)

### Collection Structure

- **CSRF Token** - Get initial token
- **Login** - Password verification → Pending state
- **Verify 2FA** - Complete authentication
- **Get Current Admin** - Requires full auth
- **Reauthenticate** - Sensitive operation verification
- **Logout** - Terminate session

Start with **Get CSRF Token**. The Postman cookie jar follows administrative cookie rotation, and collection tests capture replacement CSRF tokens after password verification and 2FA. Set account credentials in a private local environment.

---

## Security Considerations

1. **Never log sensitive data**: Passwords, TOTP codes, recovery codes are excluded from logs
2. **CSRF token rotation**: New token issued on every auth state change
3. **Session isolation**: Admin sessions completely separate from user sessions
4. **Absolute expiration**: 8-hour hard limit cannot be extended by reauthentication
5. **Rate limiting**: Multiple layers prevent brute force
6. **Replay protection**: TOTP time-step tracking prevents code reuse
7. **Recovery code hashing**: Stored as bcrypt hashes, single-use
8. **Secure cookies**: HttpOnly, Secure, SameSite=Lax
9. **Account deactivation check**: Verified on every authenticated request

---

## Administrative authorization and session management

The current administrative role and permissions are available at `GET /api/v1/admin/auth/permissions`. Use `GET /api/v1/admin/auth/sessions` to list active owned sessions. Revoking one or all other sessions requires the administrative cookie, the current CSRF token, and fresh single-use reauthentication. See the [authorization and session security guide](03-admin-authorization-security.md) for route contracts and integration tests.

## Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.0 | 2026-12-05 | Initial implementation per Prompt 09 |

---

*Generated for Taqaddomi Platform - Admin Authentication API v1*
