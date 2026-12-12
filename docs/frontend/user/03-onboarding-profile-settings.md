# U03 — Onboarding, profile and account settings

Implemented on `feature/U03-user-onboarding-profile-settings`, from U02 dark-theme checkpoint `5af589260a5d10573dd0f208c3cad13d576fe148` (descendant of the requested `9b849907b8d023132c16bb741ae1c4b25fbf9570`). U04 has not started. Unrelated F11, Admin and backend working changes are excluded.

## Interfaces and scope

- `/app/onboarding`: optional active-category interests, up to ten, save/resume, complete or skip. Registration and Google completion lead here; navigation remains available. Completed/skipped users can edit interests later without reopening onboarding.
- `/app/profile`, `/users/:username`: actual own/public profile projections, reference cover/avatar/header/statistics positions, approved **Trackers / Posts / About** tabs and honest unavailable states for future tracker/social statistics and activity. No fabricated achievements, counts or followers.
- Edit Profile: name, bio, occupation, location, external links, protected avatar/cover upload/removal; public preview and settings links.
- `/app/settings`: server-persisted language, theme, timezone, notification and messaging preferences; account visibility and per-field public sharing; username change, identity confirmation, selectable export and account lifecycle dialogs.
- `/account/recover`: explicit password or linked-Google proof, then reactivation/cancellation and mandatory visibility review. Restoration requires a new login.
- Existing password change, Google link/disconnect, session listing/revocation and non-blocking email verification are reused. No duplicate authentication or Admin UI is introduced.

English/Arabic, LTR/RTL, light/dark/system themes, busy/error/success states, keyboard-accessible tabs and native modal focus management are supported. The messaging preference is saved for its future checkpoint; it does not enable messaging.

## API contract

Base: `/api/v1/user`. Existing web-session cookies and CSRF are required for mutations. Responses use `{ "data": ... }`; Laravel validation returns 422. Owner routes require an active ordinary-user session; Admin authentication grants no access. Sensitive mutations are session-blocked and throttled. Unknown, private and blocked public profiles return 404.

| Method | Relative path | Purpose / request |
|---|---|---|
| GET | `/profiles/{username}` | Eligible public projection; private owners use `/me/profile` |
| GET | `/profiles/{username}/images/{kind}` | Authorized avatar/cover bytes; no public storage URL |
| GET | `/me/profile` | Own editable projection and capability flags |
| PATCH | `/me/profile` | Editable fields and visibility/sharing flags |
| GET | `/me/settings` | Preferences, onboarding, identity-proof expiry, cancellation days |
| PATCH | `/me/settings` | `locale`, `theme`, IANA `timezone`, `messaging_privacy`, notification flags |
| GET | `/categories` | Active selectable categories |
| POST | `/me/onboarding` | `action: save/complete/skip`, optional `interests: [id]`, `current_step` |
| PATCH | `/me/interests` | `interests: [id]`; empty array clears selections |
| POST | `/me/images/{kind}` | Multipart `image`; kind `avatar` or `cover` |
| DELETE | `/me/images/{kind}` | Remove current image |
| POST | `/me/username` | `username`, sensitive identity proof |
| POST | `/me/lifecycle` | `action: deactivate/delete`, exact `confirmation: DEACTIVATE/DELETE`, `acknowledged: true`, identity proof |
| POST | `/lifecycle/prove` | Guest `identity` (email/username), `password`; returns short-lived lifecycle state |
| GET | `/lifecycle/status` | Guest proof-bound status, restore eligibility and cancellation deadline |
| POST | `/lifecycle/restore` | `confirmation: REACTIVATE/CANCEL DELETION`, `reviewed_visibility: true` |
| GET | `/me/exports` | Latest 20 own statuses, completion and expiry timestamps |
| POST | `/me/exports` | `selection`, identity proof; 202 with pending ID |
| POST | `/me/exports/{id}/download` | Fresh identity proof; protected ZIP download |

These are **19 method/path combinations**. The existing `/api/v1/user/auth/google/redirect` also accepts `intent: prove/recover`, using the existing state, PKCE and stable linked Google subject. It never restores an account merely by completing OAuth.

Profile validation: full name 2–80, bio 300, occupation/country 80, city 100, at most five HTTP/S links of 2,048 characters. Public sharing keys: `show_bio`, `show_occupation`, `show_country`, `show_city`, `show_links`, `show_interests`. Fields omitted by the projection are not substitutes for empty private data. Email, birth date, credentials, private settings and internal storage paths never appear in public responses. DOB/role/verification mutation attempts are ignored by the editable allowlist.

## Privacy, identity and lifecycle

Private is the default. Minors remain private, cannot add external links, and have effective messaging privacy `nobody`. Only verified adults may publish a public profile. Unverified users may edit their own profile and use general platform functionality. Both directions of blocking prevent public access. Legacy external links are sanitized on output.

Switching public to private requires frontend confirmation and makes existing shared trackers/entries private and published posts unpublished, without deleting them. A later public change never republishes old content. Reactivation also makes content private.

Username changes normalize ASCII usernames, require current password or a single-use Google identity proof, enforce a 30-day cooldown and reserve the old name for 90 days. Registry writes and account updates are transactional. Old profile URLs do not redirect. Google proof lasts five minutes and binds the account, auth version and device; consuming it requires a new proof for another sensitive action.

Deactivation and deletion requests revoke sessions/Remember Me, invalidate queued/ready exports, disable reminders and immediately hide the account through existing access rules. Deactivation is reversible without a deadline. Deletion cancellation defaults to 30 days, configurable with `USER_DELETION_CANCELLATION_DAYS`; status returns the actual deadline. Guest identity proof never logs the account in. Explicit restoration consumes the proof, preserves moderation bans/restrictions, restores private visibility and requires a fresh login. Security events and queued mail/database notices contain no credentials or archive URLs.

**Permanent deletion remains pending an approved retention policy by owner decision.** No account purge is scheduled. After the cancellation window, the account remains pending deletion; it is not silently deleted or automatically restored. Commercial, audit, moderation and recipient-copy retention must be resolved before implementing irreversible removal.

## Images and exports

Images accept actual JPEG/PNG/WebP, avatar at most 5 MB and cover 10 MB, maximum 4096×4096 plus a memory-budget guard. GD decodes and re-encodes WebP to remove EXIF/GPS and appended payloads. SVG is rejected. Private UUID paths, ownership, readiness and current profile authorization are checked before serving bytes with private/no-store headers. Replacing/removing an image cleans only this feature's unreferenced profile assets. Presentation uses the reference's center/cover positioning; no manual crop editor or automated visual-content classifier is claimed.

Free queued exports reuse `data_exports`, `MediaAsset`, private storage and the database queue. Selections: `account`, `settings`, `tracking`, `community`, `messages`, `ai`, `transactions`, `media`. ZIP contains JSON, tabular CSV and authorized media; CSV escapes spreadsheet formulas. Sensitive credential/token/admin fields are excluded by explicit column projections. One routine request per seven days; completed archives are downloadable for seven days. Failed/expired requests may be retried. Missing/expired artifacts fail closed.

**Messages currently means eligible authored messages only, not the complete approved message scope.** Received copies are deferred to U09. Export-only checks require a valid accepted direct conversation, exact current participants, eligible accounts/age pairing, no blocks, and nondeleted/unrestricted authored content. Shared-resource references are not expanded. Media requires current source authorization and ownership/readiness; an arbitrary uploader/media ID grants no export access. A stored message/media authorization manifest is rechecked before publication and download; revoked scope expires and removes the archive. Account-version checks prevent publication after revocation.

U09 must reuse and extend this export system with canonical message-history authorization, received-copy integration and the mandatory tests in [09-message-export-requirements.md](09-message-export-requirements.md). No ordinary messaging API or future feature is implemented here.

## Reference fidelity and themes

Reused original `pages/profile/index.html`, `pages/profile/styles.css`, `pages/profile/script.js` presentation and existing `components/app-shell.js`, `components/appearance.js`, shared CSS/local fonts/icons from `C:\Users\Orange\Projects\repo\-Msterpiece-idea-\Taqaddomi\ui design`. The original profile CSS snapshot is retained under `frontend/src/features/user/profile/reference/profile.css`; React uses scoped copies plus semantic overrides.

Cover height, avatar sizing, content columns, statistics placement, spacing, radii, typography and tactile buttons follow the reference. Necessary documented differences: real user data; unavailable future activity/statistics; approved Trackers/Posts/About tabs; translations; additional settings/lifecycle screens; accessible dark surfaces/cover and readable new controls. New primary buttons retain `#58CC02` and use dark text; control boundaries use `--user-control-border` (`#69775f` light, `#849179` dark). Existing `--user-*` surface/text/muted/border/focus/status tokens remain the styling contract. Overrides are confined to User roots. Existing U02 auth/shell appearance is preserved; the previously documented light shell primary-text contrast exception is not claimed fixed globally by U03.

Six identical-viewport comparisons have original on the left and implementation on the right:

| Variant | Comparison | Additional rendered interfaces |
|---|---|---|
| Desktop light, 1440×1000 | [Profile](03-screenshots/u03/desktop-light-profile-comparison.png) | [Editor](03-screenshots/u03/desktop-light-editor.png), [settings](03-screenshots/u03/desktop-light-settings.png), [onboarding](03-screenshots/u03/desktop-light-onboarding.png), [recovery](03-screenshots/u03/desktop-light-recovery.png) |
| Desktop dark, 1440×1000 | [Profile](03-screenshots/u03/desktop-dark-profile-comparison.png) | [Editor](03-screenshots/u03/desktop-dark-editor.png), [settings](03-screenshots/u03/desktop-dark-settings.png), [onboarding](03-screenshots/u03/desktop-dark-onboarding.png), [recovery](03-screenshots/u03/desktop-dark-recovery.png) |
| Mobile light, 390×844 | [Profile](03-screenshots/u03/mobile-light-profile-comparison.png) | [Settings](03-screenshots/u03/mobile-light-settings.png), [onboarding](03-screenshots/u03/mobile-light-onboarding.png) |
| Mobile dark, 390×844 | [Profile](03-screenshots/u03/mobile-dark-profile-comparison.png) | [Settings](03-screenshots/u03/mobile-dark-settings.png), [onboarding](03-screenshots/u03/mobile-dark-onboarding.png) |
| Arabic RTL light, 390×844 | [Profile](03-screenshots/u03/mobile-ar-light-profile-comparison.png) | [Settings](03-screenshots/u03/mobile-ar-light-settings.png), [onboarding](03-screenshots/u03/mobile-ar-light-onboarding.png) |
| Arabic RTL dark, 390×844 | [Profile](03-screenshots/u03/mobile-ar-dark-profile-comparison.png) | [Settings](03-screenshots/u03/mobile-ar-dark-settings.png), [onboarding](03-screenshots/u03/mobile-ar-dark-onboarding.png) |

All six profile comparisons and representative settings/onboarding/editor/recovery captures were inspected. Browser fixtures are synthetic; screenshots demonstrate rendering, not live provider/database integration. No prototype localStorage business state is copied.

## Migration and deployment

1. Apply additive migration `2026_12_12_220000_add_personal_export_scope` using the normal reviewed deployment migration command (`php artisan migrate --force` in deployed environments). It adds nullable `selection` JSON and `auth_version` to existing `data_exports`; no demo/account seed or older migration is changed. Existing archives lacking a valid authorization manifest are not downloadable through U03.
2. Use a PHP 8.4-compatible runtime with matching GD/WebP, ZipArchive and the normal database extensions. Uploads fail safely with 503 when GD/WebP is unavailable. The local elevated PHP 8.4/GD binaries were mismatched; functional image tests used matching PHP 8.5.11. PHP 8.4 image-runtime integration is not claimed verified.
3. Keep the `local` disk private and writable. Do not expose `profiles/` or `exports/` through a public symlink/CDN. Set PHP/proxy upload limits to permit the approved maxima while retaining application validation.
4. Run database queue workers for exports and account notices, with a job timeout of 600 seconds and `DB_QUEUE_RETRY_AFTER` greater than that (for example 660). Configure mail delivery and run the existing scheduler. `users:prune-personal-exports` runs hourly in batches of 100, deleting expired ZIP assets only. It never purges accounts.
5. Keep existing Google credentials/callback and session settings from U01.3. Optional `USER_DELETION_CANCELLATION_DAYS` defaults to 30; the UI reads its value from the API. Clear/rebuild deployment config/route caches through the normal release workflow.

These are deployment instructions; no development/demo migrations, accounts, credentials or normal `.env` were changed during U03 verification.

## Verification record

Only targeted checks were run; no full backend regression or live Google OAuth was performed.

| Check | Actual result |
|---|---|
| Earlier affected SQLite selection: U03, Google authentication and verification/access | 38 tests, 333 assertions passed before the final added conversation/configuration cases; unaffected results retained |
| Final U03 SQLite `UserProfileSettingsTest` | 22 tests, 151 assertions passed |
| Final isolated MariaDB `UserProfileSettingsTest` + `UserProfileConcurrencyTest` | 23 tests, 155 assertions passed; dedicated port 33319, exact isolated process shut down |
| U03 Edge workflow/visual cases | 8 passed, zero failed/skipped; six variants include computed Save Profile text contrast ≥4.5:1. Scoped Vite shutdown released stalled Windows teardown; runner exited 0 |
| Existing Google/session Edge cases | 5 passed, including byte-identical corrected login/registration screenshots; retained successful result |
| Production build / TypeScript | Passed; existing bundle-size advisory remains |
| Focused frontend oxlint | Passed |
| Scoped PHP Pint and staged whitespace | Passed; only U03 files included |
| PHP 8.4 compatibility syntax check | All 23 U03 PHP files passed on PHP 8.4.0; image-runtime caveat above remains |

Coverage includes profile projection/visibility/blocks, minors, active interests, optional onboarding, preference persistence, sanitized image handling/private delivery, username reservation, CSRF/throttling, explicit lifecycle recovery/expiry, moderation preservation, User/Admin isolation, export ownership/credential exclusion, stale-worker invalidation, authored/received separation, unrelated/deleted/restricted/blocked/age-ineligible conversations, restricted media and post-generation access changes. Initial harness/runtime/fixture issues were corrected before the reported passing runs. Live mail/queue deployment, live OAuth and a full production integration pass remain unverified.
