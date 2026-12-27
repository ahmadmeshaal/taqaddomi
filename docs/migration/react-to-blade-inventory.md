# User interface migration inventory

Baseline reflects the Laravel Blade MVC implementation adopted on `taqaddomi-blade-primary`. API paths below are relative to `/api/v1/user`. Target URLs preserve existing paths. There is no dedicated Creator page in this router. Unknown URLs fall back via Laravel routing and are excluded from the count.

M05 applies shared visual parity corrections across the implemented pages below without changing their migration or access status. See [M05 visual verification](m05-visual-parity.md) for the actual browser coverage, screenshots, and limitations.

M06 audited all 24 destinations against the original React route declarations and Laravel web routes: 24/24 mapped (20 implemented workflow/redirect destinations, four explicit unavailable destinations). M06.1 resolved the remaining local verification blocker and M06.2 checked all 24 destinations after retiring the obsolete User React runtime. The four placeholders remain intentionally unavailable; live Google OAuth is deferred to pre-production. Historical per-page labels below retain their original milestone evidence. See [M06 integration report](m06-integration-report.md).

| URL and target URL | Blade view / controller | Access | Page or workflow | Primary API | Migration | Verification |
|---|---|---|---|---|---|---|
| / | `routes/web.php` (`user.landing`) | Guest/user | Original landing for HTML guests, dashboard redirect for signed-in users, unchanged JSON API response | — | Implemented | Verified (UI02) |
| /login | `UserPageController@login` (`user.auth.credentials`) | Guest | Sign in and remember device | `auth/login` | Implemented | Verified (M01) |
| /register | `UserPageController@register` (`user.auth.credentials`) | Guest | Register private account | `auth/register` | Implemented | Verified (M01) |
| /forgot-password | `user.auth.recovery` (`mode=forgot`) | Guest | Request reset | `auth/forgot-password` | Implemented | Verified (M01) |
| /reset-password | `user.auth.recovery` (`mode=reset`) | Token holder | Validate and replace password | `auth/reset-password` | Implemented | Verified (M01) |
| /verify-email | `user.auth.recovery` (`mode=verify`) | Token holder | Verify address | `auth/verify-email` | Implemented | Verified (M01) |
| /change-password | `user.auth.recovery` (`mode=change`) | User | Change password | `auth/change-password` | Implemented | Verified (M01) |
| /account/recover | `user.auth.restore` | Guest with proof | Restore eligible account | `lifecycle/restore` | Implemented | Verified (M01) |
| /google/complete | `UserPageController@google` (`user.auth.google`) | Pending OAuth | Complete registration | `auth/google/complete` | Implemented | Verified (M01) |
| /google/error | `user.auth.google-error` | Guest | Explain OAuth failure | — | Implemented | Verified (M01) |
| /account/security | `UserPageController@security` (`user.auth.security`) | User | Manage sessions and Google connection | `auth/sessions` | Implemented | Verified (M01) |
| /users/{username} | `ProfilePageController@publicProfile` (`user.public-profile`) | Visibility policy | View permitted profile and trackers | `profiles/{username}` | Implemented | Verified (M02) |
| /trackers/{id} | `TrackerPageController@show` (`user.trackers.show`) | Visibility policy | View permitted tracker, entries and calendar | `trackers/{id}` | Implemented | Verified (M03) |
| /app | `PersonalDashboardController` (`user.dashboard`, `user.analytics`) | User | Dashboard, activity and date-range analytics | `dashboard`, `analytics` | Implemented | Verified (M04) |
| /app/profile | `ProfilePageController@show` (`user.profile`) | Owner | Edit profile and images | `me/profile` | Implemented | Verified (M02) |
| /app/onboarding | `ProfilePageController@onboarding` (`user.onboarding`) | Owner | Select interests and profile details | `me/onboarding` | Implemented | Verified (M02) |
| /app/settings | `ProfilePageController@settings` (`user.settings`) | Owner | Preferences, username, lifecycle and export | `me/settings` | Implemented | Verified (M02) |
| /app/my-trackers | `TrackerController@index` (`user.trackers.index`) | Owner | List, filter and create trackers | `trackers` | Implemented | Verified (M03) |
| /app/my-trackers/{id} | `TrackerPageController@show` (`user.trackers.show`) | Authorized user | Manage tracker, entries, media, habit and calendar | `trackers/{id}` | Implemented | Verified (M03) |
| /app/add-entry | `TrackerController@index` (`user.trackers.index`) | Owner | Log progress | `trackers/{id}/entries` | Implemented | Verified (M03) |
| /app/community-feed | `user.unavailable` | User | Unavailable screen | - | Placeholder only | Verified screen (M04/M06) |
| /app/messages | `user.unavailable` | User | Unavailable screen | - | Placeholder only | Verified screen (M04/M06) |
| /app/insights-and-recap | `user.unavailable` | User | Unavailable screen | - | Placeholder only | Verified screen (M04/M06) |
| /app/notifications | `user.unavailable` | User | Unavailable screen | - | Placeholder only | Verified screen (M04/M06) |
