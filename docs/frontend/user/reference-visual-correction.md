# User reference visual correction

The original files in `C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design` are read-only visual authority. Reviewed both implemented reference-backed pages (`login`, `create-account`), their styles, shared navbar, buttons, appearance script and dark-mode stylesheet. Recovery/reset/verification/change-password screens have no corresponding original pages. `/app` is still the documented temporary account screen, not an implemented dashboard.

## Implementation

`ReferenceChrome.tsx` converts the original public navbar and Google SVG presentation to JSX. `UserAuth.tsx` uses the original card, form, field, checkbox and tactile-action markup/classes. Original CSS/config/class snapshots live in `auth/reference`; `scripts/build-user-reference.cjs` compiles their Tailwind 3 configuration with the original forms plugin, then scopes selectors to the user root. This isolated development dependency prevents the reference's Tailwind 3 defaults/preflight from altering Admin's Tailwind 4 design. The production build regenerates the scoped stylesheet. No prototype authentication JavaScript is imported.

Plus Jakarta Sans and Material Symbols are served locally. The former needs an explicit family alias because the installed variable-font package otherwise declares a different family name. Arabic retains Tajawal. Existing recovery screens reuse the original card/input/button dimensions and colors; original visual primitives replace previous custom authentication styling.

## Required differences

- Registration additionally requires username, DOB, minimum-age/private-account explanation and the approved 8–128-character password policy. These make the card taller; source padding, field heights and presentation remain intact.
- Login accepts email or username. Truthful production help replaces prototype “any password”/browser-only storage copy. Remember Me does not promise the prototype's unsupported 30-day duration.
- At the correction checkpoint Google presentation was retained with `aria-disabled`. U01.3 makes these same buttons functional without changing their appearance; see the authentication guide. Marketing navigation remains visible but unavailable destinations are inert and labeled. No future pages were implemented.
- The prototype's prechecked legal agreement is unchecked/disabled until approved legal documents and consent handling exist. It does not assert false consent. HTTP preview displays “Local preview” instead of claiming SSL; HTTPS retains “SSL Encrypted”.
- Existing Arabic translations and RTL adaptations remain; narrow Arabic navbar spacing is reduced only where translated labels otherwise overflow. Theme preference includes the existing system option.
- Recovery and the temporary account screen have no matching reference pages. Their minimum necessary layouts use original authentication ingredients. Verification is an inline, non-blocking notice with resend/countdown. `/app` requires authentication, not verified email; restricted operations remain backend-enforced.
- Original dark-mode heading/Remember Me contrast limitations are retained for fidelity, not silently redesigned. The full local Material Symbols font is approximately 4 MB; no remote font dependency is introduced.

## Visual verification

`scripts/compare-user-reference.cjs` renders original HTML read-only in isolated Microsoft Edge contexts, replaces only CDN dependencies with locally resolved fonts and original compiled utilities, and prevents prototype authentication scripts from executing. Corrected pages use separate unauthenticated contexts with mocked identity responses; no development/demo accounts or database records are changed.

Eight side-by-side pairs cover login/register at 1440×1000 and 390×844, light and dark. Original is left; corrected is right. The script records card geometry, font, background, overflow and thresholded pixel differences in [measurements](screenshots/reference-correction/measurements.json). Login card x/y/width/height/padding/background must match exactly in all four comparisons. Text differences and required registration additions preclude a zero full-page pixel difference; the metric is diagnostic, not a false claim of pixel identity.

- [Desktop login](screenshots/reference-correction/login-desktop-light-comparison.png)
- [Mobile login, dark](screenshots/reference-correction/login-mobile-dark-comparison.png)
- [Desktop registration](screenshots/reference-correction/register-desktop-light-comparison.png)
- [Mobile registration, dark](screenshots/reference-correction/register-mobile-dark-comparison.png)

Focused functional verification uses existing mocked Edge cases for registration/client policy/CSRF, logout, recovery, verification countdown, password change and verified/unverified account access. Backend authentication, Argon2id, session isolation and feature-level verification enforcement are unchanged. No backend regression or live account mutation is needed for this presentation-only correction. See implementation progress for actual results.
