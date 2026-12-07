# Administrative authentication and session security

F02 connects the F01 React layout to the Laravel administrative cookie session. It adds English and Arabic login, authenticator and recovery-code verification, authenticated routing, safe identity attribution, permission filtering, logout and account security.

## Startup and URLs

Start Laravel in one terminal.

```powershell
Set-Location C:\Users\Orange\Projects\taqaddomi\backend
rtk proxy php artisan serve --host=localhost --port=8000
```

Start the frontend in a second terminal.

```powershell
Set-Location C:\Users\Orange\Projects\taqaddomi\frontend
rtk proxy npm ci
rtk proxy npm run dev -- --host localhost --port 5173 --strictPort
```

Open [admin sign-in](http://localhost:5173/admin/login). Account security is at `/admin/account-security`. The development layout preview remains at `/admin-preview/dashboard`. Production builds exclude that preview. The Vite proxy supports the same-origin `/api/v1/admin` default. A deployment using `VITE_ADMIN_API_URL` must retain the backend's approved origin and cookie configuration.

## Connected contracts

| Endpoint under `/api/v1/admin` | Use |
|---|---|
| GET `/csrf-token` | Bootstrap the current cookie and CSRF token before writes |
| POST `/auth/login` | Email/password creates pending two-factor state |
| POST `/auth/2fa/verify` | Submit six-digit TOTP or 20-character recovery code |
| GET `/auth/me` | Resolve current identity and session expiry after verification and refresh |
| GET `/auth/permissions` | Obtain current role permissions |
| POST `/auth/logout` | End the backend session before clearing client identity |
| POST `/auth/reauth` | Confirm password and fresh TOTP or recovery code |
| GET `/auth/sessions` | Paginated owned sessions |
| DELETE `/auth/sessions/{session_ref}` | Revoke an individual other session after confirmation |
| POST `/auth/sessions/revoke-others` | Revoke other sessions after confirmation |
| GET `/auth/2fa/status` | Current two-factor status and recovery count |
| POST `/auth/2fa/recovery-codes/regenerate` | Confirm and disclose newly generated codes once |

The authentication provider starts initializing and resolves identity plus permissions before rendering protected content. It represents unauthenticated, pending verification, authenticated, expired and temporarily unavailable states. It rechecks on window focus and schedules the backend's absolute expiry when provided. Unauthorized session responses discard identity and grants. A failed network check blocks protected content with a retry action.

The backend has no pending-authentication inspection endpoint. Reloading during the password-to-second-factor interval therefore returns to sign-in. Cancelling verification clears local pending state and entered secrets. A subsequent login replaces the backend pending challenge. Redirect destinations are fixed local routes. Direct unauthorized section routes display Access Denied independently of the sidebar.

CSRF values stay in module memory and rotate from backend responses. Passwords and second-factor fields clear after submissions. Only theme and language preferences use browser storage. The client maps credentials, verification, throttling, CSRF, forbidden and unavailable responses to safe localized messages. It performs no automatic write replay.

## Sensitive operations

`ReauthenticationDialog` receives the selected operation as an in-memory callback. It requests a fresh proof and immediately submits that operation once. Fields clear after every attempt. Cancellation before submission closes the dialog, and cancellation is disabled while confirmation and the mutation are in progress. A rejected or expired proof requires another explicit confirmation.

The account page checks each relevant self-service permission before fetching data or displaying controls. Current sessions cannot be revoked individually in the UI. Fresh recovery codes exist only in page memory until the disclosure dialog closes or the page unmounts. The backend remains the authorization authority.

## Verification and local integration

Run `rtk proxy npm run build`, `rtk proxy npm run lint` and `rtk proxy npm run test:smoke` from the frontend directory. Playwright uses separate test development port 5175 and production preview port 4173. Set `F01_BROWSER_CHANNEL=msedge` to use the installed Edge browser.

Browser authentication tests use synthetic mocked responses. The separate Laravel SQLite tests exercise actual login, two-factor verification, sessions and recent reauthentication with isolated synthetic fixtures.

TypeScript and the production build passed. The build reports a 550 kB main-chunk advisory. Lint completed with four warnings, two existing shadcn Fast Refresh warnings and two effect-loading advisories. All ten frontend browser cases passed, including six F02 authentication and session cases. The final authentication-helper integration was checked again with the six focused cases. Existing real Laravel SQLite tests passed 23 cases with 270 assertions. Full backend regression was deferred. The rendered Arabic mobile sign-in screenshot was inspected and is available under the ignored `frontend/test-results` directory.

Local setup repair on 2026-12-07 applied the existing admin auth-version, session-security metadata and admin-invitation migrations to the development database. The live CSRF endpoint returned 200 and the session endpoint returned the expected unauthenticated 401. Edge rendered the real login form successfully against Laravel. The frontend, Laravel and XAMPP database were started using their existing configuration. Other pending feature migrations still require the normal deployment workflow. Complete authenticated browser verification requires a provisioned administrator, followed by sign-in, TOTP or a recovery code, refresh, account security, fresh confirmation and sign-out. Real administrator credentials were preserved.
