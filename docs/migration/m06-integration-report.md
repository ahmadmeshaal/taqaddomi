# M06 — User MVC final integration and cleanup gate

**Status: verification performed; final acceptance and React removal blocked.**

M01–M05 are recorded as completed in [migration progress](react-to-blade-progress.md). The starting checkpoint was `448c3e0` (`feat(user): complete M05 Blade UI visual parity`) on `feature/blade-primary`. The detailed [route inventory](react-to-blade-inventory.md) remains authoritative. No new platform feature, dependency, database migration, API contract, or Admin React source change was introduced.

## Route and workflow coverage

The original named route declarations in `UserAuth.tsx` and `UserApplication.tsx` were compared to `backend/routes/web.php` and `backend/routes/user-pages.php`.

| Group | Routes | Finding |
|---|---:|---|
| Identity, recovery, sessions and root redirect | 11 | Mapped; local auth and recovery views, session management and pending OAuth route implemented |
| Public profile and public tracker | 2 | Mapped; visibility authorization retained |
| Dashboard, profile, onboarding and settings | 4 | Mapped; implemented; see parity limitations below |
| Tracker list/detail and Add Entry | 3 | Mapped; implemented; see parity limitations below |
| Future destinations | 4 | Mapped to authenticated unavailable screens, not working product features |
| Total | 24 | 24/24 mapped; not equivalent to full functional acceptance |

The four future destinations are Community Feed, Messages, Insights and Recap, and Notifications. Personal dashboard analytics already implemented at `/app` are distinct from Insights and Recap. `/` redirects HTML clients according to authentication; its existing non-HTML API response remains available. `/google/complete` requires a pending OAuth session. Laravel returns 404 for unknown paths rather than using the React wildcard fallback. No standalone Creator route exists in the original inventory.

## Integration changes

- Restored adult profile external-link editing (including clearing all links) through the existing PATCH profile API and its validation, age restrictions and CSRF middleware. The real browser confirms addition, display and removal of the links.
- Removed the native password-required constraint from sensitive settings forms where the existing server supports password **or** one-time Google identity proof. The server remains responsible for validating and consuming proof, and rejects requests without proof. No password or authorization rule was relaxed.
- Updated three Admin authentication tests to expect the intentional HTML root redirect while preserving their existing session-isolation assertions. Admin application code remains unchanged.

## Verification

| Check | Result |
|---|---|
| User Vite production build (`npm --prefix backend run build -- --configLoader runner`) | Passed before and after the profile fix |
| Existing Admin/React production build (`npm run build` in `frontend`) | Passed, including reference CSS generation, TypeScript and Vite; large-chunk warning remains |
| Edge Blade browser matrix (`frontend/tests/blade-browser.mjs`) | Passed before and after the fixes; 155 screenshots per run, including 390/768/1440 pixel layouts, English/Arabic and light/dark |
| Focused SQLite retries for GD-dependent and changed Admin session tests | 13 passed, 175 assertions |
| Affected SQLite suites (`tests/Feature/User`, `tests/Feature/Admin/Auth`) | Sequential run: 257 tests, 2684 assertions, 2 failures, 8 skipped; one failure was the newly added test's stale model assertion, one was missing FFprobe (see below) |
| Final focused M06 account test after correcting test fixture/assertions | Passed: 1 test, 17 assertions; the FFprobe failure remains open |
| Git whitespace check | Passed (working-copy line-ending conversion warnings only) |

The browser run performs real login, tracker creation, progress entry creation, profile editing, account menu/logout, and representative public and authenticated routing and responsive checks on a temporary SQLite database. New browser coverage validates profile link addition and clearing. It does not independently exercise every export, lifecycle, OAuth, habit or media workflow. The screenshots from the final run are in the local temporary `taqaddomi-blade-test-LlUlqn/screenshots` directory; retained M05 reference captures remain documented in [M05 visual verification](m05-visual-parity.md).

Initial regression runs exposed missing GD in the local PHP configuration; enabling the installed extension resolved the ten affected errors. An overlapping test retry conflicted with the shared isolated `backend/storage/testing.sqlite` test path and was discarded in favor of a sequential run. This is not the development/demo database. The sequential run covers authentication, CSRF, validation, session isolation, authorization, private images and protected media, but video upload remains unverified. SQLite skips include engine-specific checks. No full-repository or isolated MariaDB regression was completed for M06.

## Open blockers and limits

- `JourneyEntryTest::test_video_containers_have_a_playable_stream_and_serve_ranges` receives HTTP 503 because FFprobe is unavailable in this environment. The fail-closed behavior is intentional; install FFprobe or configure `JOURNEY_FFPROBE` per [media deployment requirements](../frontend/user/04.2-progress-entries-media.md), then rerun the existing test and protected video browser workflow. Do not disable video validation.
- Remaining React/Blade differences requiring acceptance or correction: existing entry edit link is not prefilled in Blade; the shared app header shows initials rather than uploaded profile image; the original shell's onboarding prompt and Add Entry active-tracker filtering are not fully matched. Habit quick check-in placement also differs. These are existing workflow/presentation differences, not requests for new features.
- Live Google OAuth, browser data export/lifecycle and all remaining habit/media interaction variants were not verified end-to-end in this run. The existing API tests are not a substitute for missing browser acceptance.
- Final regression on isolated MariaDB, deployment routing/origin verification, and a build after actual legacy removal are outstanding. Build success before removal is not evidence that removing legacy dependencies is safe.
- Git remote fetch could not update linked-worktree metadata due to filesystem permissions. Local starting checkpoint verified; no commit or push performed.

## React removal decision and production readiness

**Removed legacy files: none.** `frontend/src/App.tsx` still lazily imports `UserAuth` as a non-Admin wildcard, and the reference CSS generator consumes legacy User reference files. Consequently these files cannot be classified as unused purely because Laravel provides equivalent route destinations. Preserve Admin React, shared dependencies, the approved design/reference assets and the REST APIs. Only remove runtime User React files after the parity and verification gates pass and the reference asset dependencies are disentangled without visual loss; then rerun both production builds and affected regression/browser checks.

The existing Blade application can be built and reviewed locally. Final migration production readiness is **not cleared**. No persistent development/demo database was changed, no legacy source deleted and no next milestone started.

Suggested commit after review (checkpoint only, not M06 completion):

```sh
git add README.md backend/resources/js/user-actions.js backend/resources/views/user/partials/profile-content.blade.php backend/resources/views/user/settings.blade.php backend/tests/Feature/Admin/Auth/AdminLogoutTest.php backend/tests/Feature/Admin/Auth/AdminSecurityInvalidationTest.php backend/tests/Feature/Admin/Auth/AdminSessionManagementTest.php backend/tests/Feature/User/BladeAccountPagesTest.php docs/migration/react-to-blade-inventory.md docs/migration/react-to-blade-progress.md docs/migration/m06-integration-report.md frontend/tests/blade-browser.mjs implementation-progress.md
git commit -m "fix(user): verify M06 MVC integration and document cleanup blockers"
```

## M06.1 — Remaining MVC migration blockers

This section supersedes the earlier M06 parity and regression findings. The M06 changes were still uncommitted at the start of M06.1, so they were preserved. No User React files were removed or changed; the REST API, Admin React and existing authorization/validation services are unchanged.

### Corrected parity

- The Blade entry editor pre-fills the existing link, omits an unchanged link from native form data (preserving the existing attachment), and sends a changed or cleared link through the existing validated entry mutation.
- Sidebar and topbar avatars use the existing protected profile image URL with the initials fallback and existing image styles.
- Dashboard shows the existing optional onboarding prompt only until completion or skip, matching the original React condition.
- Add Entry always selects active, unarchived owner trackers, including when a different status is requested, without changing the `/api/v1/user/trackers` contract or My Trackers filtering. The picker disables ineligible Habits and the shared owner tracker card exposes the existing native quick check-in action.
- Browser verification uncovered a Habit form submitting the Journey-only `target_date` field. It is now disabled/hidden for Habits; backend validation is unchanged. Personal export download uses the existing authenticated API with CSRF and a Blob download, like React, without changes to download authorization or the export job.
- Affected account-session test assertions were scoped to the tested owner: the initial MariaDB regression included devices from other concurrency-test fixtures. Existing direct unauthorized-session and remember-token assertions are retained.

### M06.1 verification results

| Check | Result |
|---|---|
| M06.1 focused Blade account test | 1 passed, 28 assertions |
| Final affected SQLite suites (`tests/Feature/User`, `tests/Feature/Admin/Auth`) | 258 tests, 2722 assertions: 249 passed, 1 failed (FFprobe), 8 engine-specific skips |
| Final affected isolated MariaDB 10.4.32 suites (same files) | 258 tests, 2771 assertions: 257 passed, 1 failed (FFprobe), no skips |
| Directly affected Blade account and User profile/settings suites after final form edits | 31 passed, 326 assertions |
| User Vite production build | Passed |
| Targeted real Edge workflows | Passed across separately verified scenarios: entry link addition/preservation/edit/removal, avatar upload/render, onboarding skip/prompt dismissal, active-only picker, Habit creation/card check-in, personal export request/queue preparation/download, deactivation, password proof and account reactivation |
| Visual inspection | Only affected desktop (1440), tablet (768), and mobile (390) views captured and inspected; no 155-image matrix recaptured |

The MariaDB instances were initialized in fresh temporary datadirs, bound to loopback, and verified by server port, datadir, version and owned PID before schema creation. The final instance was port 33364, PID 52188, dedicated `taqaddomi_testing` schema; it was shut down normally. Earlier setup attempts failed closed before migrations, and the first regression on port 33363, PID 36944 found the owner-count test assertion issue in addition to FFprobe. Both owned processes were stopped, and no development/demo database or XAMPP service was altered. Tests use PHP 8.5.11 with installed GD enabled per process. Temporary datadirs and logs were retained for diagnostics.

Targeted Edge evidence (local temporary paths): `taqaddomi-blade-test-KyN3L3/screenshots` contains the inspected onboarding, entry edit, tracker picker and avatar captures; `taqaddomi-blade-test-skvOZe/screenshots` contains the inspected Habit check-in capture. The export download completed after aligning CLI and PHP web-server temporary storage configuration (`variables_order=EGPCS`). Two test-created avatar files from the initial run's storage mismatch were identified by their isolated fixture database records and individually removed; no existing application media was touched. The combined rapid export/lifecycle scenario hit the existing five-per-minute identity limiter (429); the isolated lifecycle-only scenario passed without any limiter modification, and the combined script now waits for the actual time window. Browser checks did not include playable video or live Google OAuth.

### Remaining environment blockers

- `ffprobe` is unavailable on PATH and was not found in checked conventional install locations; `JOURNEY_FFPROBE` is unset. Both engines fail only `JourneyEntryTest::test_video_containers_have_a_playable_stream_and_serve_ranges` with the intended HTTP 503. Install the FFmpeg distribution including `ffprobe.exe` and expose that binary to the PHP process PATH or set `JOURNEY_FFPROBE` to its absolute path. Verify `ffprobe -version`; then rerun the existing test and protected-video browser upload/range checks. Never weaken validation.
- Live Google OAuth cannot be exercised: the local checkout has no `backend/.env`, and `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` are not configured in the process. A dedicated test OAuth client and registered matching callback are needed; the existing fake-provider integration tests ran as part of both affected suites.
- Route-origin/deployment checks and post-React-removal builds remain outside this checkpoint. Do not remove legacy React or claim final production readiness while verification blockers remain.

Reproduce the targeted Edge path with `BLADE_TEST_M061=1` (plus `BLADE_TEST_SQLITE_EXTENSION=1` and `BLADE_TEST_GD_EXTENSION=1` on this PHP installation); run `node frontend/tests/blade-browser.mjs`. It uses a disposable database and storage; the optional `BLADE_TEST_M061_REMAINING=1` flag retries the Habit/export/lifecycle portion only, or `BLADE_TEST_M061_LIFECYCLE_ONLY=1` runs the standalone lifecycle scenario. The original matrix remains available by default.

**M06.1 status: implementation and targeted workflow verification complete; final acceptance remains blocked by FFprobe and live OAuth setup.** User React is retained. No new milestone was started, and no commit or push performed. Suggested checkpoint commit, after reviewing/staging the intended M06 and M06.1 changes: `git commit -m "fix(user): resolve MVC parity blockers and verify isolated regression"`.

### M06.1 environment verification follow-up (2026-12-26)

Only the outstanding environment checks and previously failing video test were repeated. Existing implementation, passing regression evidence and browser captures were preserved.

| Check | Actual result |
|---|---|
| FFprobe executable | `ffprobe -version` failed: binary not found on PATH; checked conventional Windows installation locations with no match |
| Effective Laravel media config | Uncached testing configuration resolves `journey-media.ffprobe` to the default `ffprobe` command; `JOURNEY_FFPROBE` unset |
| Isolated SQLite playable video/range test | 1 test, 2 assertions, 1 failure, 0 skipped; expected 201, actual 503 |
| Isolated MariaDB 10.4.32 playable video/range test | 1 test, 2 assertions, 1 failure, 0 skipped; expected 201, actual 503 |
| Effective Google OAuth config | Client ID, client secret and redirect URI all absent; neither `backend/.env` nor `backend/.env.testing` exists in this checkout, and corresponding process environment variables are unset |
| Live Google OAuth | Not executed; no configured test client or redirect URI. No credentials or tokens were displayed. |

Both test runs selected `JourneyEntryTest::test_video_containers_have_a_playable_stream_and_serve_ranges`. The failure occurs at the first upload assertion; MP4 playback/range verification and the subsequent WebM case were not reached. The existing `JourneyEntryMedia::validateVideo` intentionally fails closed with HTTP 503 when the executable cannot be resolved. No validation or test was changed.

The dedicated MariaDB instance used loopback port 33365, verified PID 48896, a new temporary data directory and the isolated `taqaddomi_testing` schema. Its identity was checked before schema creation and its owned process was stopped normally after testing. The existing development/demo databases and XAMPP service were not modified.

**Acceptance gate: BLOCKED.** Provide an actual FFprobe executable on PATH or set `JOURNEY_FFPROBE` to its absolute path; configure the dedicated Google test OAuth client and registered callback privately. Then rerun only the failing video test on both engines, verify the protected-video browser workflow, and complete live OAuth verification. M06.2 was not started: no legacy User React files removed, no application code changed in this follow-up, no builds or unaffected tests repeated, and no commit or push performed.

### M06.1 targeted retry and approved OAuth deferral (2026-12-26)

The owner explicitly deferred live Google OAuth verification until pre-production. Existing Google authentication remains unchanged; live OAuth is no longer a migration-cleanup gate, but remains a pre-production acceptance requirement. The following checks were run without repeating unaffected regression tests:

| Check | Actual result |
|---|---|
| FFprobe availability | `ffprobe -version` still fails: executable not found on the workspace PATH. Checked local/user and machine WinGet package/link locations and conventional FFmpeg installation paths; no executable found. `JOURNEY_FFPROBE` remains unset. |
| Isolated SQLite playable-video test | 1 test, 2 assertions, 1 failure, 0 skipped; expected 201, actual 503 |
| Isolated MariaDB 10.4.32 playable-video test | 1 test, 2 assertions, 1 failure, 0 skipped; expected 201, actual 503 |
| Mocked Google OAuth (`GoogleAuthenticationTest.php`, SQLite) | 13 passed, 158 assertions, no failures or skips |
| Live OAuth | Deferred by owner until pre-production; no live credentials requested or exposed |

Both playable-video reruns selected `JourneyEntryTest::test_video_containers_have_a_playable_stream_and_serve_ranges`. The first protected video upload fails closed as designed; the range and subsequent WebM assertions were not reached. The dedicated MariaDB instance used verified loopback port 33366, owned PID 18996, a fresh temporary data directory and the `taqaddomi_testing` schema; its process was stopped after testing. No development/demo database was changed.

**M06.2 remains blocked solely by the required FFprobe verification.** The workspace must be able to execute the installed `ffprobe.exe`; a successful install in another terminal or environment does not establish availability here. Open a fresh PowerShell and run `Get-Command ffprobe | Select-Object -ExpandProperty Source` and `ffprobe -version`. If the installation is found, pass its actual absolute executable path as `JOURNEY_FFPROBE` in the testing process, then rerun the outstanding protected-video test on both engines before cleanup. No React source, API, authentication behavior, security validation or tests were modified in this follow-up. No M06.2 route/build/browser checks were run because the gate did not pass.

The owner subsequently confirmed FFprobe 9.1 in their interactive PowerShell and supplied its absolute WinGet installation path. The workspace can inspect the executable's metadata, but both direct execution and opening it for reading return Windows `Access is denied`. This is now an executable-access blocker rather than a missing installation. Ask the owner to copy the installed binary to the authorized temporary directory and verify it there; do not alter Windows permissions or bypass media validation. No regression test was repeated while the executable remained inaccessible.

## M06.1 final environment verification and M06.2 acceptance (2026-12-26)

This section supersedes the earlier blocked status. M01–M05 are documented, and the owner authorized cleanup once the remaining video checks passed, with live Google OAuth explicitly deferred to pre-production.

### Acceptance results

| Check | Verified result |
|---|---|
| FFprobe / Laravel media configuration | FFprobe 9.1 executable copied by owner to `%TEMP%/taqaddomi-ffprobe.exe`; workspace execution passed. The process-local `JOURNEY_FFPROBE` override was used for actual Laravel validation, without changing security rules. |
| SQLite protected video validation | 1 passed, 15 assertions (`JourneyEntryTest::test_video_containers_have_a_playable_stream_and_serve_ranges`) |
| Isolated MariaDB protected video validation | 1 passed, 15 assertions (same test, MariaDB 10.4.32, loopback port 33367, owned PID 18488, fresh temporary data directory; stopped after testing) |
| Previously affected regression suites | Retain M06.1 passing results (249 SQLite and 257 MariaDB passes; the sole failing test now passes independently on both engines; 8 SQLite engine-specific skips). This is cumulative verification, not a fresh full-suite run. |
| Post-cleanup SQLite affected account regression | 31 passed, 388 assertions (`BladeAccountPagesTest`, `GoogleAuthenticationTest`, `UserRecoveryTest`) |
| Live Google OAuth | Deferred by owner; mocked provider flows passed (including previous 13 tests / 158 assertions). No secret exposure or removal of Google authentication. |
| User Blade production assets | Passed (`npm --prefix backend run build -- --configLoader runner`) |
| Admin React production assets and TypeScript | Passed (`npm --prefix frontend run build`); non-fatal bundle-size warning |
| Post-cleanup real Edge User smoke | 24/24 original destinations checked, including 4 explicit unavailable screens and Google completion fail-closed without pending proof. Protected MP4/WebM uploads, both HTTP 206 ranges, guest denial, login/logout and route redirects passed using isolated SQLite and storage. |
| Post-cleanup real Edge Admin smoke | Two targeted Playwright tests passed: session/TOTP/permissions/logout and protected routes/production preview fail-closed. On Windows, the test-owned Node web-server processes remained alive during teardown; stopped only those exact processes. Playwright reported `2 passed` and exited 0. |

No full screenshot matrix or unaffected successful suites were repeated. No persistent development/demo database, existing REST API contract or media validation was altered. M06.1's verified native forms, components, sessions, authorization and browser workflows remain in place.

### Verified cleanup and architecture

- Laravel is the sole Guest/User runtime; Admin and Super Admin continue on the React frontend. All 24 mapped destinations are retained (20 implemented workflow/redirect destinations, 4 explicit future-feature placeholders: Community Feed, Messages, Insights and Recap, Notifications).
- Retired 21 obsolete TypeScript/TSX runtime files under `frontend/src/features/user/`: `auth/{GoogleAndSessions,ReferenceChrome,UserAuth,UserRecovery}.tsx`, `auth/{password-policy,user-api}.ts`, `layout/{PersonalAnalytics,PersonalDashboard,UserApplication}.tsx`, `profile/{AccountRecovery,AccountSettings,OnboardingPage,ProfilePage}.tsx`, `profile/profile-api.ts`, `trackers/{ActivityCalendar,HabitActivity,JourneyCalendar,JourneyEntryPanels,JourneyPages}.tsx`, and `trackers/{habit-schedules,journey-format}.ts`. The only external runtime import was the UserAuth route in `App.tsx`; the Admin-only fallback now redirects to `/admin/login`.
- Archived 15 historical User React browser specs and their 12 dedicated Playwright configurations in `legacy-user-react-tests/` rather than deleting their evidence. Active Admin specs and Laravel browser harness remain. The Admin build no longer regenerates User reference CSS; original CSS, manual reference generator, approved design assets, screenshots and shared dependencies remain. The legacy-reference comparison script is historical and requires the original React checkout, not the current Admin origin.
- Default User recovery/OAuth link origin now follows Laravel `APP_URL` unless `USER_FRONTEND_URL` is explicitly set. The example uses port 8000; existing deployment overrides must be updated to the Laravel origin. Admin origin configuration and API contracts remain unchanged.

**Local MVC acceptance: complete. Production release: conditional on pre-production live Google OAuth, deployed origin/callback configuration, and FFprobe availability for the production PHP process.** The temporary FFprobe path is test-only. No further milestone, commit or push was started.
