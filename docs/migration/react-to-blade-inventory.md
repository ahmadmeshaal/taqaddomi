# User interface migration inventory

Baseline includes uncommitted U06.2 analytics. API paths below are relative to `/api/v1/user`. Target URLs preserve existing paths. There is no dedicated Creator page in this router. Unknown URLs currently use a client fallback and are excluded from the count.

| URL and target URL | React component | Access | Page or workflow | Primary API | Migration | Verification |
|---|---|---|---|---|---|---|
| / | UserAuth | Guest/user | session redirect | auth/me | Pending | Pending |
| /login | AuthForm | Guest | Sign in and remember device | auth/login | Pending | Pending |
| /register | AuthForm | Guest | Register private account | auth/register | Pending | Pending |
| /forgot-password | RecoveryPage | Guest | Request reset | auth/forgot-password | Pending | Pending |
| /reset-password | RecoveryPage | Token holder | Validate and replace password | auth/reset-password | Pending | Pending |
| /verify-email | RecoveryPage | Token holder | Verify address | auth/verify-email | Pending | Pending |
| /change-password | RecoveryPage | User | Change password | auth/change-password | Pending | Pending |
| /account/recover | AccountRecovery | Guest with proof | Restore eligible account | lifecycle/restore | Pending | Pending |
| /google/complete | GoogleComplete | Pending OAuth | Complete registration | auth/google/complete | Pending | Pending |
| /google/error | GoogleError | Guest | Explain OAuth failure | — | Pending | Pending |
| /account/security | AccountSecurity | User | Manage sessions and Google connection | auth/sessions | Pending | Pending |
| /users/{username} | PublicProfilePage | Visibility policy | View permitted profile and trackers | profiles/{username} | Pending | Pending |
| /trackers/{id} | PublicJourney | Visibility policy | View permitted tracker, entries and calendar | trackers/{id} | Pending | Pending |
| /app | PersonalDashboard + PersonalAnalytics | User | Dashboard, activity and date-range analytics | dashboard, analytics | Pending | Pending |
| /app/profile | ProfilePage | Owner | Edit profile and images | me/profile | Pending | Pending |
| /app/onboarding | OnboardingPage | Owner | Select interests and profile details | me/onboarding | Pending | Pending |
| /app/settings | AccountSettings | Owner | Preferences, username, lifecycle and export | me/settings | Pending | Pending |
| /app/my-trackers | MyJourneys | Owner | List, filter and create trackers | trackers | Pending | Pending |
| /app/my-trackers/{id} | JourneyDetails | Authorized user | Manage tracker, entries, media, habit and calendar | trackers/{id} | Pending | Pending |
| /app/add-entry | DashboardEntry | Owner | Log progress | trackers/{id}/entries | Pending | Pending |
| /app/community-feed | UserApplication | User | Unavailable screen | — | Pending | Pending |
| /app/messages | UserApplication | User | Unavailable screen | — | Pending | Pending |
| /app/insights-and-recap | UserApplication | User | Unavailable screen | — | Pending | Pending |
| /app/notifications | UserApplication | User | Unavailable screen | — | Pending | Pending |
