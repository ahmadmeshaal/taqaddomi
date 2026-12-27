# U07 Social relationships

Followers and Following on My Profile open the relationship manager. It has paginated sections for accepted followers, accepted following, incoming requests, outgoing requests, and blocked accounts. Each page shows up to 15 records. The manager also links to followed trackers and accepts an exact username for opening a private account’s request page. Public profiles show counts for publicly discoverable accounts that the viewer can see. Owners see counts for their eligible accepted relationships, including private accounts.

| Blade route | Workflow |
| --- | --- |
| `GET /app/relationships/{section?}` | List relationships, requests, or blocks |
| `GET /app/relationships/lookup?username=…` | Go to the exact account’s relationship page |
| `GET /app/relationships/people/{username}` | View follow request status and eligible private profile details |
| `POST /app/relationships/people/{username}/{operation}` | Follow, unfollow, accept, reject, cancel, remove, block, or unblock |
| `GET /app/relationships/trackers` | List followed trackers and unfollow even if a tracker is unavailable |
| `POST /app/relationships/trackers/{tracker}/{operation}` | Follow or unfollow a tracker |

The routes use the existing User session, authorization, CSRF, and throttling. Existing REST contracts and the Admin Postman collection are unaffected because these are Blade form routes.

## Access and lifecycle

- Accounts remain private by default. Verified adults can follow eligible public adult accounts immediately. Following a private account or any follow involving a minor requires the recipient to accept. Unknown-age and unverified accounts are ineligible. Minors stay out of public discovery and can use approved user requests. Tracker follows are direct actions available to eligible adults on shared, visible Journey and Habit trackers.
- Pending requests count toward neither followers nor following. Only the recipient can accept or reject. Only the sender can cancel. Accepted edges can be removed by the follower through Unfollow or by the recipient through Remove follower.
- An approved follower can see the existing owner-selected profile fields in the signed-in private profile view. This does not expose a minor’s city or links, or unlock private images, trackers, entries, or members-only content. The public profile URL and REST endpoint continue to deny private profiles. Followed trackers that become unavailable show an unlabeled placeholder with an unfollow control.
- Blocking removes accepted follows, pending requests, and tracker follows between the two accounts in both directions. Follow relationships with other accounts stay intact. Profile, tracker, entry and protected media routes retain their bidirectional checks. Unblocking removes only the actor’s block. Neither unblocking nor recovery recreates follow relationships removed by blocking.
- Changing a profile to private preserves accepted follows and makes previously shared content private. Deactivation and pending deletion preserve accepted follows, pending requests, and tracker follows. Relationship lists and counts hide disabled accounts, and followed tracker lists exclude trackers owned by disabled accounts before pagination. Disabled accounts cannot send, receive, or approve requests.
- Recovery makes existing relationships visible again where current authorization and privacy permit. Pending requests still require approval. Previously shared trackers and entries stay private after recovery. The [existing retention policy](03-onboarding-profile-settings.md) leaves permanent deletion unavailable pending approval of retention rules, including after the cancellation window.
- U07.1 supersedes the relationship deletion behavior in `e941ee0`. It preserves existing rows. If an earlier deployment already deleted relationships, the missing rows cannot be inferred or reconstructed by this change.
- Mutations lock both account rows in ID order. Tracker follows lock the tracker after the account rows, matching existing tracker write order. The existing unique keys backstop duplicate prevention. The milestone adds no migration or dependency.

## Verification

- Isolated SQLite affected suite: 44 passed, one MariaDB-only skip, 549 assertions. The final social and profile/settings follow-up passed 28 tests with 274 assertions and one MariaDB-only skip after adding legacy recovery cleanup.
- Isolated MariaDB: 33 passed with 326 assertions in the affected run. The final social and profile/settings follow-up passed 29 tests with 281 assertions. An independent InnoDB connection verified that both account rows were locked before a competing relationship mutation could proceed.
- Edge with isolated SQLite and two real User sessions verified exact username lookup, request, approval, private field access, tracker follow and unfollow, block and unblock, and viewport layout at 1440, 768 and 390 px. The browser covered English light and Arabic RTL dark.
- User Vite production build passed. Full platform regression was deferred. Community Feed, posts, comments, reactions, messaging and notification delivery remain outside U07.

Conventional Commit message: `feat(user): add follow and block relationships`.

## U07.1 lifecycle verification

The directly affected relationship, account lifecycle, recovery, privacy, and concurrency tests passed on isolated databases. SQLite passed 15 tests with 284 assertions and skipped the two MariaDB lock cases. MariaDB passed all 17 tests with 295 assertions. The tests cover both account disable paths, retained pending and accepted rows, filtered counts and tracker lists, explicit recovery, and exact-pair blocking. No migration or UI template change is required.
