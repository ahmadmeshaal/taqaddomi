# U02 — User application layout and navigation

Base: `feature/U01.4-authentication-final-integration`, `ccd3c9e0c51c4ea4cf27721a9ec55468c735c65d`.

## Shared shell and integration

`features/user/layout/UserApplication.tsx` converts the original `components/app-shell.js` presentation to React. It uses the existing User `/me`, CSRF and logout APIs, preferences provider, local Plus Jakarta Sans/Tajawal/Material Symbols fonts and non-blocking verification notice. Admin routes and session infrastructure remain separate. Account security and password recovery keep their existing routes and screens.

The reference source is `C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design`. Original `styles/theme.css`, `components.css`, `buttons.css`, `dark-mode.css` and `pages/dashboard/styles.css` are retained in `layout/reference/`; runtime copies scope their selectors under `.user-app-root`. The dashboard reuses `pages/dashboard/index.html` structure. `integration.css` handles the account menu, verification addition, local font names, reduced motion and RTL. The original appearance script was inspected; production preferences retain light/dark/system rather than prototype storage. No prototype authentication or business storage is imported.

The shell retains 260px desktop and 200px compact navigation, 72px header, 680px mobile breakpoint, tactile controls, mobile header and five-destination bottom navigation. Desktop navigation order follows the reference. The account menu links to existing security/password screens and logout. Requests recheck identity on navigation and window focus; any shell API 401 signs out. No heartbeat prolongs idle sessions. Laravel continues to enforce session expiry and restrictions.

## Routes

| Route | U02 behavior |
| --- | --- |
| `/app` | Authenticated dashboard foundation |
| `/app/community-feed` | Unavailable |
| `/app/messages` | Unavailable |
| `/app/my-trackers` | Unavailable |
| `/app/insights-and-recap` | Unavailable |
| `/app/notifications` | Unavailable |
| `/app/settings` | Unavailable, links to existing account security |
| `/app/profile` | Unavailable |
| `/app/add-entry` | Unavailable |
| `/account/security`, `/change-password` | Existing authenticated screens |

Unauthenticated application access redirects to `/login`. Unverified users enter the shell and navigate normally. Placeholder routes explicitly describe their unavailable state. Search is disabled and named as unavailable. No tracker, social, messaging or profile mutations are implemented. No new endpoints, dependencies, migrations or deployment settings are required.

## Visual comparison and deliberate differences

Original and implementation were rendered with Edge at identical 1440×1000 desktop and 390×844 mobile sizes. Original external requests are blocked; local font files are embedded in the disposable reference page, so comparisons have working icons and fonts. Reference seed data exists only in that disposable browser context.

Side-by-side images place original on the left and implementation on the right:

- [Desktop light](03-screenshots/u02/desktop-light-comparison.png)
- [Desktop dark](03-screenshots/u02/desktop-dark-comparison.png)
- [Mobile light](03-screenshots/u02/mobile-light-comparison.png)
- [Mobile dark](03-screenshots/u02/mobile-dark-comparison.png)
- [Arabic RTL dark mobile](03-screenshots/u02/mobile-ar-dark-comparison.png)

Inspected all five comparisons. Shell geometry, navigation order, card geometry, original palette and tactile styling are retained. This is not a claim of identical pixels: actual identity replaces the prototype persona; the current identity API does not expose a profile image, so initials are used. Prototype unread counts/red notification dot, levels, streaks, activity checks and tracker records are omitted. Weekly dates are real; activity is explicitly unavailable, not zero. The focus panel uses the original empty-state styling, changing its height and the vertical position of subsequent mobile cards. The verification notice and account menu are necessary production additions. Arabic translates shell/dashboard text where the original dashboard stays English in RTL. Original dark-mode contrast shortcomings (white week cells and community card) are retained rather than redesigned. Theme preferences include system mode.

## Verification

- Production build including TypeScript and original auth CSS compilation passed; focused lint passed.
- Six U02 Edge cases: navigation through all placeholders, unverified access, theme/language, logout, unauthenticated/expired access, overflow and five matched reference captures.
- Five existing mocked Google/session cases passed, including corrected login/registration byte-identity checks, Google completion, session revocation and Google-only protection.
- Existing U01.4 backend verification is reused. No backend implementation changed, full backend regression/live Google OAuth was not run, and development/demo databases were not modified.

Browser authentication transport uses synthetic fixtures. Live authenticated integration, full dashboard aggregates (U06), search and all listed placeholder features remain future work. The existing build chunk-size advisory remains. U03 is not started.

## U02 theme correction

The later [theme consistency correction](02.1-theme-consistency.md) supersedes the dark contrast limitations above. Layout fidelity remains mandatory; known theme/accessibility defects must not be copied.
