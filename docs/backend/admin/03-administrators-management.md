# Administrator management and secure enrollment (Prompt 14)

## Scope and roles

Administrative identities live in `admins` and use the `admin` guard. Regular users live in `users` and use the `web` guard. Only a fully authenticated Super Admin can use `/api/v1/admin/admins/*`. The fixed catalog remains at 70 permissions; ordinary Admins receive none of the `admins.*` permissions. The protected Super Admin may be listed and viewed, but every cross-account mutation rejects it. The database's single Super Admin constraint remains in force.

The `admins.recovery_required` column is the sole additional account state field. Effective state is derived in this order: `inactive` when `is_active` is false, `recovery_required` when the flag is true, `active` when 2FA is confirmed, and `pending_enrollment` otherwise. Existing accounts retain their credentials and 2FA data. Invitations do not activate disabled accounts.

## Permissions and endpoints

All management endpoints require `admin.auth`, `admin.super`, the listed permission, and the encrypted administrative session cookie. Mutations use CSRF protection. **Proof** means a fresh, single-use password and second-factor reauthentication through `POST /auth/reauth` in the same administrative session.

| Method and path after `/api/v1/admin` | Permission | Proof | Result |
| --- | --- | --- | --- |
| `GET /admins` | `admins.view` | No | Filtered, sorted, paginated allowlisted identities |
| `GET /admins/statistics` | `admins.view` | No | Account and lifecycle counts |
| `GET /admins/{admin}` | `admins.view` | No | Safe account, enrollment, security, session and activity summaries |
| `POST /admins` | `admins.create` | Yes | Ordinary Admin and initial invitation, 201 |
| `PATCH /admins/{admin}` | `admins.update` | Yes | Full name and username only |
| `POST /admins/{admin}/deactivate` | `admins.deactivate` | Yes | Disable, rotate generation and revoke sessions and invitations |
| `POST /admins/{admin}/reactivate` | `admins.reactivate` | Yes | Enable with old sessions and invitations still revoked |
| `POST /admins/{admin}/invitation/resend` | `admins.create` | Yes | Replace a pending enrollment invitation |
| `POST /admins/{admin}/security/reset` | `admins.security.reset` | Yes | 503 until independent identity verification is available |
| `GET /admins/{admin}/sessions` | `admins.sessions.view` | No | Target-owned active opaque session references |
| `DELETE /admins/{admin}/sessions/{session_ref}` | `admins.sessions.revoke` | Yes | Revoke a target-owned session |
| `POST /admins/{admin}/sessions/revoke-all` | `admins.sessions.revoke` | Yes | Rotate target credential generation and revoke sessions |
| `GET /admins/{admin}/activity-history` | `admins.view`, `audit_logs.view`, `security_events.view` | No | Sanitized target audit and security events |
| `POST /auth/enrollment/validate` | Invitation token | No | Restricted 15-minute enrollment context |
| `POST /auth/enrollment/setup` | Restricted context | No | Password hash prepared and new TOTP setup key shown once per setup |
| `POST /auth/enrollment/confirm` | Restricted context | No | TOTP confirmed and ten recovery codes returned once |

The three enrollment POST requests require the administrative CSRF token and remain separate from full authentication. All responses under the administrative prefix use `Cache-Control: no-store`; setup and confirmation also use a no-referrer policy. Use the current `X-CSRF-TOKEN` after session rotation.

List filters: `search`, `role`, `is_active`, `enrollment_status`, `registered_from`, `registered_to`, `sort_by`, `sort_direction`, `page`, and `per_page` (default 20, maximum 100). Sorting accepts only `id`, `full_name`, `username`, `email`, `created_at`, and `last_login_at`. Activity filters: `event_type`, `from`, `to`, `page`, `per_page`.

## Creation and invitation

Create with `{"full_name":"New Administrator","username":"new_admin","email":"new.admin@example.test"}`. Name is limited to 80 characters, username to 24, and normalized email to 254. Username and email must be unique among administrators. The server always assigns `role=admin` and an inaccessible random placeholder password. Password, role, permissions, activation and security fields in the request are rejected. The account cannot log in before confirmed TOTP enrollment.

The additive `admin_invitations` table has the target and issuer administrator IDs, purpose, SHA-256 token hash, credential generation, recipient-email snapshot, expiry, consumption and revocation timestamps. A 32-byte random token is delivered only to the bound recipient. It expires after 24 hours. The administrator row lock serializes issuance and confirmation; reissue revokes previous invitations. Email changes, deactivation and credential-generation changes make old invitations unusable. Only the hash is persisted. The management response never contains the token. A daily `admin:prune-invitations` job removes at most 500 invitation rows per run after 90 days; audit records remain.

Delivery is synchronous through a configured Laravel mail transport. `delivery_status=submitted_to_transport` means the transport accepted the message, not that the recipient opened it; tests use `captured`. A transport error returns `failed`, leaving the account pending and the invitation unusable without the secret. Production blocks the `log` and `array` mailers and requires an HTTPS `ADMIN_ENROLLMENT_FRONTEND_ORIGIN`. Configure a trusted SMTP or supported provider transport and `MAIL_FROM_ADDRESS`. The URL carries its token in a fragment (`/admin/enrollment#token=...`); the future React page must remove the fragment from browser history and avoid third-party tracking. No React page or real production delivery was verified here. Do not queue the mail without reviewing encryption of queue payloads.

## Restricted enrollment

Start with the administrative CSRF endpoint, then POST the token to `/auth/enrollment/validate`. Invalid, expired, revoked, consumed, ineligible, or generation-mismatched tokens return `INVALID_ENROLLMENT_INVITATION`. A successful validation rotates the session ID and CSRF token and stores only an invitation-bound context for at most 15 minutes. This session does not pass `admin.auth` and cannot access dashboards or management routes.

POST `/auth/enrollment/setup` with `{"password":"NEW_ADMIN_PASSWORD","password_confirmation":"NEW_ADMIN_PASSWORD"}`. The password must have at least 12 characters, mixed case, a digit, a symbol and at most 72 bytes with bcrypt; it is not trimmed. Only a hash and encrypted pending TOTP secret are stored in the database-backed session. The setup key and local `otpauth://` URI are returned to that restricted session. No external QR service is used.

POST `/auth/enrollment/confirm` with `{"code":"012345"}`. The target and invitation are rechecked under row locks. A successful TOTP saves the password hash, encrypted TOTP secret, accepted time step, confirmation timestamp and ten individually hashed recovery codes. The invitation is consumed atomically, credential generation changes, and old sessions are revoked. The ten plaintext recovery codes appear in that response only. The restricted session is destroyed; a normal password plus fresh TOTP login is required. A lost response cannot be replayed to retrieve codes.

## Lifecycle, sessions and audit

Deactivation and reactivation require a reason of 10–1000 characters. Deactivation increments `auth_version`, revokes persisted administrative sessions, invalidates pending password login by generation, and revokes invitations. Reactivation keeps all those old credentials revoked. Cross-account single-session revocation checks the opaque reference and target owner under lock. Bulk revocation increments `auth_version` and also invalidates pending login and invitations, while preserving the password and confirmed 2FA secret. The controlling Super Admin session and regular-user sessions are not targets.

The module writes allowlisted `audit_logs` records for management mutations and enrollment completion and relevant `security_events`. Enrollment audit actor is null because the invited administrator has only a restricted credential; the issuer is retained on the invitation. Audit failure rolls back the associated database mutation. Neither audit nor API serialization includes passwords, token hashes, TOTP secrets, recovery codes or session payloads. Activity history returns only action/event names, identifiers, timestamps and target references.

## Remote recovery boundary

`POST /admins/{admin}/security/reset` is registered and authorized, but deliberately returns `RECOVERY_VERIFICATION_UNAVAILABLE` (503) without changing the account. The project has no independent process to verify that the recipient requesting recovery is the intended administrator. Super Admin authorization or an email address alone does not establish that fact. A trusted server operator must use the existing `admin:reset-2fa` command after separate identity verification. Remote recovery needs an approved identity-check and secure delivery process before this endpoint can be activated.

## Deployment and verification

Apply `2026_12_05_140000_create_admin_invitations.php` additively on the intended database. Configure an HTTPS enrollment origin and non-logging mail transport. Keep administrative sessions and the application tables on the same transactional connection. Use the imported Postman collection with disposable administrators and a private local environment for passwords, token and cookies; never export real values. Authenticated management reads allow 60/minute, mutations 10/minute, enrollment 20/minute per source, and confirmations 5/15 minutes per invitation.

The Prompt 13 baseline was reproduced before changes: MariaDB 134 passed, 1,836 assertions; SQLite 125 passed, 9 skipped, 1,525 assertions. Final SQLite regression passed 137 tests with 1,691 assertions and skipped ten MariaDB-specific cases. Final MariaDB 10.4.32 regression passed 147 tests with 2,007 assertions and no skips. The invitation-issuance test used independent InnoDB connections and observed lock contention. Skip reasons are recorded in the root [implementation log](../../../implementation-progress.md).
