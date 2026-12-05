# Administrative users management

This module supports regular-user lookup, operational activity summaries, moderation history, and account moderation. Administrative identities remain in `admins`, separate from user account records.

## Endpoints and permissions

The base path is `/api/v1/admin/users`. Every request requires completed administrative authentication. Requests use the administrative cookie, and mutations also use the current `X-CSRF-TOKEN`. The existing limit is 120 administrative requests per minute, with a separate limit of 10 user mutations per minute. Permission names come from the existing 70-entry catalog.

| Method and path | Permission | Result |
|---|---|---|
| `GET /` | `users.view` | Searchable paginated regular accounts |
| `GET /statistics` | `users.view` | Account status and verification snapshots, registration counts, and effective restriction counts |
| `GET /{user}` | `users.view` | Allowlisted account details and restriction summary |
| `GET /{user}/activity-summary` | `users.view` | Aggregate tracker and engagement counts, with age protections |
| `GET /{user}/moderation-history` | `users.view`, `moderation.actions.view` | Account-scoped moderation history |
| `POST /{user}/warn` | `users.warn` | Records a warning for an active account |
| `POST /{user}/suspend` | `users.suspend` | Creates a temporary account restriction |
| `POST /{user}/restore` | `users.restore_temporary` | Revokes an identified temporary suspension |
| `POST /{user}/ban` | Super Admin, `users.ban`, recent reauthentication | Applies a permanent account restriction |
| `POST /{user}/unban` | Super Admin, `users.restore_permanent`, recent reauthentication | Revokes an identified permanent ban |

Ordinary Admins receive the read, warning, temporary suspension and temporary restoration capabilities from their role. `UserManagementPolicy` uses the administrative actor, required permission and target context. A regular user has no authority through this policy. User identifiers resolve after route authentication and permissions. Lists and statistics keep their own static routes.

## Queries and privacy

The list accepts `search`, `status`, `email_verified`, `account_visibility`, `age_group`, `is_creator`, `plan`, `registered_from`, `registered_to`, `sort_by`, `sort_direction`, `page`, and `per_page`. Search supports exact numeric IDs and literal substrings of username and full name. Super Admin can also look up an exact email address. List and detail responses omit email addresses and exact birth dates. `age_group` accepts `minor`, `adult`, or `unknown`. Creator filters require `creators.view`. Plan filters require `plans.view` and `subscriptions.view` and use current Free or Premium entitlement rules. Creator summary and subscription summary fields also require an adult target.

Page size defaults to 20 and caps at 100. Sorting accepts `id`, `username`, `full_name`, `created_at`, or `account_status`. The default is creation time then ID descending. Registration and history date filters use inclusive dates in the dashboard reporting timezone. Statistics and adult activity use the [dashboard period conventions](01-dashboard-overview-analytics.md#date-ranges-buckets-and-comparisons).

Details expose the ID, name, username, account status, effective status, visibility, email verification boolean, registration date, and effective restriction type/end time. Statistics reuse dashboard registration and stored status definitions. Effective restriction counts use distinct retained affected accounts by type. An account with an overlapping suspension and ban can contribute to both effective restriction counts.

Activity uses the dashboard's tracker and publication predicates. Archive takes precedence over current active/completed counts. Adults may receive aggregate period entries, surviving comments, publications, and accepted follow counts. For minors and accounts without a reliable adult classification, the response includes lifetime tracker and entry totals and omits the period and social breakdowns. User detail and activity expose no private journal text, tracker titles, message bodies, personal contact fields, credentials or session identifiers.

History supports `action_type`, `status`, `from`, `to`, `page`, and `per_page`. It returns account-targeted actions, timestamps, staff reasons, status, and authorized actor metadata. Report references require `reports.view`. No report evidence or reporter identity is serialized.

## Account transitions

| Starting situation | Action | Result |
|---|---|---|
| Active | Warn | Active, with a retained warning and a notification |
| Active | Suspend | Suspended for 1, 3, 7, 14, or 30 days |
| Active or supported suspension | Ban | Banned, preserving an effective suspension underneath |
| Effective suspension | Restore its action ID | Recalculates the effective state, preserving any ban or other restriction |
| Effective ban | Reverse its action ID | Recalculates the effective state, preserving any live suspension |
| Voluntary deactivation or pending deletion | Administrative mutation | Conflict, preserving the voluntary state |
| Duplicate or unsupported restriction | Mutation | Conflict unless replaying an identical receipt |
| Legacy restriction with no source action | Override or reversal | Remains blocked until reconciled |

Permanent restrictions take precedence over temporary ones for access. A restoration may affect only the supplied action owned by the target. Ordinary Admins may restore actions issued at ordinary authority. New rows preserve the issuer's role, while legacy rows use the known issuer's current role. An unknown legacy issuer requires Super Admin authority. Permanent mutations consume fresh session-bound proof inside the transaction after validating the resource and transition. Restoring an account preserves history and does not issue credentials or restore sessions. Account restrictions preserve content and commercial records.

For example:

```http
POST /api/v1/admin/users/25/suspend
Content-Type: application/json
X-CSRF-TOKEN: <session token>
Idempotency-Key: suspend-case-007

{"reason":"Repeated violations of the community guidelines.","duration_days":7}
```

A successful mutation returns `success`, `message`, and `data` with `user_id`, `moderation_action_id`, `account_status` and `suspended_until`. Restore and unban require `moderation_action_id` and `reason`. Warning, suspension, and ban may include `report_id`. Linking a report requires `reports.view` and verifies the reported user or the owner of the reported resource. The report lifecycle is preserved.

Typical errors are `401 UNAUTHENTICATED`, `403 FORBIDDEN` or `REAUTHENTICATION_REQUIRED`, `404 NOT_FOUND`, `409 INVALID_ACCOUNT_TRANSITION`, `INVALID_MODERATION_ACTION`, or `IDEMPOTENCY_KEY_REUSED`, `419 CSRF_TOKEN_MISMATCH`, `422 VALIDATION_ERROR`, and `429 TOO_MANY_REQUESTS`.

## Transactions, credentials, and retries

Mutations lock the administrative actor and target account before related moderation actions and reports. State is checked under the account lock. Audit, security-event, restriction and idempotency records commit together. Suspension and ban increment the regular user's `auth_version`, clear remembered authentication, delete the user's regular database sessions, and revoke only Sanctum token rows for that user morph. Administrative sessions and unrelated users' authentication remain isolated.

Use the `AccountAccess` resolver for future login eligibility and the `user.access` middleware on protected user routes. The middleware verifies effective restrictions and the version of a session established through the web guard. Web logins record their credential generation. Legacy sessions without a recorded generation are treated as generation 1. The module adds reusable enforcement and exercises it through test routes. Production regular-user sign-in, restricted notification access, and appeals depend on later APIs.

Supply an optional `Idempotency-Key` of 8–100 letters, digits, dots, underscores, colons, or hyphens. Identical validated requests by the same actor against the same user return the stored receipt. Changing the operation or input with the same key returns `409`. Permanent requests still pass the recent-proof middleware before receipt lookup. A retry following consumption may need fresh reauthentication, and a matching receipt does not consume the replacement proof. Receipts survive retries while both accounts exist. Without a key, repeated incompatible suspension, ban and restoration requests conflict. Separate warnings without a key are separate actions.

Audits record actual actor, target, action reference, reason, before/after effective status, restriction dates and correlation UUID. System expiry uses a null actor. Security events record suspension, ban, or restriction removal, with sanitized credential revocation totals where applicable. Laravel database notifications are queued after commit. They contain a safe event key, moderation action reference and dates, with no staff notes or reporter identity. Run the configured queue worker when using an asynchronous queue.

## Suspension expiry and dashboard consistency

Schedule Laravel once per minute in production. The registered `moderation:expire-suspensions` command processes due actions in batches of 100 by end time and ID, locks each target and action, marks the action expired, recalculates effective status, and produces one system audit/notification. It is safe to rerun. `AccountAccess` treats an ended suspension as ineffective even before the scheduler runs, while preserving other restrictions and voluntary account state.

Dashboard user and moderation cards use their existing permission-scoped cache. Overview can take up to 60 seconds to reflect a mutation, detailed analytics up to 120 seconds, attention up to 30 seconds and the recent feed up to 15 seconds. Authorized recent activity includes account moderation creation and reversal events. The Users Management endpoints query current database state. Session locks, rate counters and other cache keys are preserved.

## Tests and examples

The [Postman collection](../postman/taqaddomi-admin-auth.postman_collection.json) has ten Users Management requests and negative scenarios. Use disposable test accounts and an isolated database. Verify the scheduler and routes with `php artisan schedule:list` and `php artisan route:list --path=api/v1/admin/users -vv`. The full MariaDB 10.4.32 suite passed 134 tests with 1,836 assertions. SQLite passed 125 tests with 1,525 assertions and skipped nine MariaDB-dependent cases. The [implementation progress log](../../../implementation-progress.md#prompt-13--administrative-users-management) records the baseline and skip reasons.
