# Taqaddomi User Platform design system

## Source and boundaries

**Mandatory fidelity rule:** The reference UI is the visual source of truth. Existing reference pages must be replicated as accurately as possible, not redesigned or used merely as inspiration. Inspect and reuse the corresponding original HTML, CSS, shared components and assets before every feature. Only create designs for screens absent from the reference, following its exact visual language. Production APIs, validation and security remain authoritative; prototype authentication must never be copied.

The implemented authentication convention and resolved original/corrected comparisons are documented in [reference visual correction](docs/frontend/user/reference-visual-correction.md). Reference utility configurations, tactile borders, geometry and navigation presentation remain authoritative. Necessary additional fields reuse the original field markup. Necessary accessibility and theme-consistency corrections take precedence over known reference color defects; do not reproduce those defects. The U02 dark-theme correction is documented in [User theme consistency](docs/frontend/user/02.1-theme-consistency.md).

The primary visual authority for the Blade migration is [`Masterpiece-idea/Taqaddomi/frontend`](https://github.com/ahmadmeshaal/Masterpiece-idea/tree/a3b63352d458c7c027f27a8da565aa457efca2e2/Taqaddomi/frontend) at commit `a3b63352d458c7c027f27a8da565aa457efca2e2`, especially `pages`, `styles`, `components` and `data`. Preserve its compositions and warm, encouraging personality. This document governs User Platform work; `DESIGN.md` governs Admin. Scope user tokens to a user layout root so neither stylesheet overrides the other. [UI01–UI07 evidence and acceptance](docs/frontend/user/07-final-visual-acceptance.md) records the verified Blade scope and production differences.

## Palette and typography

Use reference `styles/theme.css` tokens: canvas `#fbf9f1`, white cards, soft surface `#faf8f0`, hover `#f2ede0`, border `#e7e2d2`, text `#1b1c17`, muted `#5f6d56`, primary `#58cc02`, darker green `#3d8f01`, green text `#2b6c00`, yellow `#ffdf92` with `#755b00` text, and red `#ff4b4b`. Landing additionally uses canvas `#fcf9f2`; retain its composition rather than forcing the Admin palette onto it.

Plus Jakarta Sans is the Latin direction, with Tajawal for Arabic. Package fonts locally during implementation; do not ship a CDN dependency or raw Material Symbols ligature text when fonts fail. Preserve the reference heading scale page by page before consolidating minor differences. Arabic uses appropriate weight and comfortable line height, without Latin tracking assumptions.

## Surfaces, rhythm and controls

Preserve cream canvas, white rounded cards, warm borders and quiet bottom-edge depth. Retain purposeful profile cover and tracker art. Do not replace these with flat administrative tables. Use a 4px spacing base, ordinarily 8–12px inside small groups, 16–24px card padding and 24–32px between sections; confirm against the source CSS for each conversion. This is a consolidation direction, not a mandate to alter the reference proportions.

Primary buttons retain the tactile darker bottom border and brief pressed translation from `styles/buttons.css`. Secondary white buttons share the warm outline. Preserve clear disabled, busy, focus and error states. Add reduced-motion support; give icon-only actions names and touch targets of at least 44px where practical. White text on bright green needs contrast verification: proposed accessibility adjustment is dark primary text or a darker green text-bearing surface, preserving the green identity and tactile edge. Do not silently replace the palette.

Forms use visible labels, field-level validation linked to inputs, clear submit/cancel order, autocomplete and password-manager support. Keep draft content after recoverable failures; prevent duplicate submission. Confirmation dialogs explain consequences and restore focus. Never use prototype localStorage authentication or business records.

User registration follows the approved [authentication policy](docs/frontend/user/01-authentication.md): 8–128 characters, uppercase/lowercase/number/special character, confirmation and compromised-password rejection. The interface must show these requirements; Laravel remains authoritative. User-only Argon2id supports the full length while existing bcrypt accounts remain compatible through the dedicated user verifier. Do not change Admin hashing or silently truncate passwords.

## Navigation and templates

Reuse public navbar and footer for landing/authentication, and the user app shell for signed-in pages: desktop sidebar, search/header, profile switch area and narrow-screen bottom navigation. Preserve active destinations and Add Entry prominence. Do not reuse the Admin shell. Narrow layouts stack cards and reveal a single messaging pane at a time; maintain safe-area/bottom-nav clearance and keyboard visibility.

Reusable User presentation uses focused Blade components and scoped CSS: tactile controls, tracker cards, progress, calendar, entry composer and profile identity. Start with the reference markup and CSS, not a new component framework. Add shared components only for repeated behavior or presentation. Admin React remains isolated from Guest and User routes.

Templates: public marketing; focused authentication form; dashboard with weekly rhythm/today focus; tracker grid; tracker detail/calendar/history; feed with optional support rail; split messaging workspace; profile cover/identity/social content; settings groups. New AI, creator and marketplace surfaces inherit these ingredients and need their own approved compositions before implementation.

## Data presentation

Calendars must use tracker-local dates, keyboard navigation, textual day/status labels and non-color cues. Empty days, rest days and unavailable data are distinct; do not invent streak/shield/XP rules from landing copy. Progress includes a meaningful label and units, not color alone. Tracker cards distinguish Journey/Habit, visibility, lifecycle and next allowed action.

Post cards retain author/time, linked progress context, media and compact reactions/comments. Private, blocked, removed or unavailable shared resources use safe placeholders; fetching content must remain server-authorized. Never render private content simply because a prototype fixture contains it.

## Themes and localization

Reference dark-mode tokens: canvas `#151812`, card `#20251d`, soft `#272d23`, border `#3c4535`, text `#f1f4eb`, muted `#b0baa5`, green text `#a5e875`. Convert broad prototype selectors to scoped user tokens. Preserve light/dark/system preferences. Use logical spacing and alignment, mirror directional navigation icons, isolate handles/dates/numbers, and keep DOM and focus order logical in RTL. Message language switching exists in the prototype; that is not proof every page is fully translated.

The landing page retains the pinned English visual structure. Its Arabic marketing copy uses the approved Journey/رحلة, Habit/عادة, tracker/متتبع and progress/تقدم terminology. Prototype numbers, XP, shields, paid plans and community actions must be marked as illustrative or upcoming in Arabic; marketing copy must not imply that unavailable production features can be used now.

## Verification contract

Review real rendered pages with authorized realistic data at desktop/tablet/mobile, English/Arabic and light/dark. Include loading, no records, validation, errors and privacy-denied states. Reference screenshots in [U00](docs/frontend/user/00-reference-design-and-architecture.md) are constrained offline captures, not pixel-perfect approved baselines. Significant visual changes require a documented proposal first.

## Permanent theme contract

All User components must implement light/dark/system from the start, using shared --user-* semantic variables from features/user/user-theme.css. Page, surface and elevated backgrounds are distinct; use the corresponding text, muted, accent, border and control-border roles. The existing --color-* variables are compatibility aliases. Avoid isolated hardcoded dark colors and do not edit generated reference styles to fix a single component. Scope all rules to User roots. Theme changes must preserve geometry and interaction. Cover forms, menus, notices, badges, calendar cells and all interaction/status states. Selected/current/disabled/completed states need structural, textual or semantic cues in addition to color. Verify actual text/background combinations and visible focus boundaries, not token names alone. Preserve light captures; document retained exceptions instead of claiming universal AA compliance.
