# UI06 — Profile and Settings visual parity

The visual authority remains `Masterpiece-idea/Taqaddomi/frontend` at `a3b63352d458c7c027f27a8da565aa457efca2e2`. UI06 uses `pages/profile/index.html`, `pages/profile/styles.css`, `pages/profile/script.js`, and the reference `styles/{theme,components,buttons,dark-mode}.css`. The source has no separate Settings, Security, Onboarding, account lifecycle, export, or public-profile screen.

## Implemented presentation

- Kept the source profile cover, sprout avatar fallback, 1080 px content width, identity layout, five-card statistics row, two-column panels and mobile stacking. The source and Blade profile hero measured **191 × 1080 × 326 px** at 1440, **191 × 512 × 326 px** at 768, and **244 × 362 × 306 px** at 390 with equivalent name and bio data.
- Restored the reference progress panel's recent tracker rows using authorized database-backed Journey and Habit records. The Trackers, Posts and About tabs retain real tracker links, the unavailable Posts state, visible personal fields, interests and validated external links. Social counts remain `—` because the source's seeded posts/follows are not production features.
- Brought Edit Profile closer to the source heading and action treatment. Real avatar/cover upload and removal still use their protected media endpoints. Username changes remain in Account Settings with identity proof; the prototype's emoji field is replaced by the real image workflow.
- Applied the profile card, border, green action, control and focus language to Account Settings, Privacy, Security, Onboarding, personal export and lifecycle forms. Existing validation, CSRF, Google proof, minor restrictions, session controls and download rules were retained. No API, database, or Admin React changes were made.

## Paired reference captures

Each pair shows the pinned original on the left and Blade on the right, using the same viewport. The reference prototype's seeded social and activity data cannot be equated with unavailable production features.

| Screen | 1440 × 900 | 768 × 1024 | 390 × 844 |
| --- | --- | --- | --- |
| Personal Profile | [pair](ui06-evidence/profile-1440.webp) | [pair](ui06-evidence/profile-768.webp) | [pair](ui06-evidence/profile-390.webp) |
| Edit Profile | [pair](ui06-evidence/edit-profile-1440.webp) | [pair](ui06-evidence/edit-profile-768.webp) | [pair](ui06-evidence/edit-profile-390.webp) |

Current-only captures cover [avatar/cover editing](ui06-evidence/profile-photos-blade-1440.webp), [public profile](ui06-evidence/public-profile-390.webp), [public English dark](ui06-evidence/public-profile-en-dark-390.webp), [Settings](ui06-evidence/settings-en-light-390.webp), [Security](ui06-evidence/security-en-light-390.webp), [Onboarding](ui06-evidence/onboarding-en-light-390.webp) and their [Arabic dark](ui06-evidence/settings-ar-dark-390.webp) counterparts. Browser verification covered personal Profile, Settings, Security and Onboarding at 1440/768/390 in English/Arabic light/dark; the guest public profile was also checked at those widths in both languages and themes. There was no horizontal overflow. Profile tab switching, guest access without edit controls and dialog viewport bounds were checked.

## Remaining discrepancies

| Priority | Difference | Reason / next consideration |
| --- | --- | --- |
| P1 | The original lower left panel contains Following and Followers with seeded people, suggested members and actions. Blade uses the requested Trackers, Posts and About tabs with authorized profile data. | Follow and post features are unavailable. No follower/post counts or members were fabricated. |
| P1 | The original Recent activity panel has seeded entry text. Blade has no separate profile activity panel. | A production-safe recent activity projection, respecting private entries and media, is not exposed to this view. Existing tracker detail pages show authorized entries. |
| P2 | The Edit Profile dialog is taller and contains occupation, location and external links; username and emoji fields from the prototype are absent. | Production profile fields and URL validation remain available. Username changes require identity proof in Settings; images are uploaded through validated protected endpoints. |
| P2 | The source avatar, cover and social values are prototype local-storage data. Blade shows saved protected images or the reference sprout fallback, real tracker/entry totals and unavailable social totals. | Necessary production data and privacy distinction. |
| P3 | Settings, Security, Onboarding, export, lifecycle and guest public profile have no original page for exact pixel comparison. | They use the established profile cards, typography, borders, controls and responsive shell. |

## Verification

- Isolated SQLite: `BladeAccountPagesTest`, `UserProfileSettingsTest`, and `UserSessionsTest` passed **40 tests / 421 assertions**. An added cross-request link assertion was removed after it proved dependent on the test harness's retained authenticated model instance; the API link update and public/private visibility tests remained in the passing suite.
- Production Vite build passed. `git diff --check` passed. Full regression was deferred under the targeted-test schedule.
- No migration or deployment configuration is required. UI05 changes were already present and uncommitted when UI06 began; UI06 did not alter their behavior.
