# Eloquent models and relationships

Laravel 12.74.0 uses 39 application models across ten namespaces. The 63 applied migrations supplied all required columns. Models use integer primary keys and ordinary timestamps except UsernameRegistry (non-incrementing string username), TrackerStatusEvent, AuditLog and SecurityEvent (event time only).

| Model | Table | Namespace | Status |
| --- | --- | --- | --- |
| User | `users` | `App\Models\Account` | Updated |
| UserIdentity | `user_identities` | `App\Models\Account` | New |
| UserSetting | `user_settings` | `App\Models\Account` | New |
| UsernameRegistry | `username_registry` | `App\Models\Account` | New |
| DataExport | `data_exports` | `App\Models\Account` | New |
| Admin | `admins` | `App\Models\Admin` | Updated |
| AdminTwoFactor | `admin_two_factor` | `App\Models\Admin` | Preserved |
| AuditLog | `audit_logs` | `App\Models\Admin` | Updated |
| SystemSetting | `system_settings` | `App\Models\Admin` | Updated |
| SecurityEvent | `security_events` | `App\Models\Security` | Updated |
| Category | `categories` | `App\Models\Tracking` | New |
| Tag | `tags` | `App\Models\Tracking` | New |
| Tracker | `trackers` | `App\Models\Tracking` | New |
| HabitRuleVersion | `habit_rule_versions` | `App\Models\Tracking` | New |
| TrackerStatusEvent | `tracker_status_events` | `App\Models\Tracking` | New |
| Entry | `entries` | `App\Models\Tracking` | New |
| Reminder | `reminders` | `App\Models\Tracking` | New |
| MediaAsset | `media_assets` | `App\Models\Media` | New |
| EntryMedia | `entry_media` | `App\Models\Media` | New |
| PostMedia | `post_media` | `App\Models\Media` | New |
| UserFollow | `user_follows` | `App\Models\Social` | New |
| Post | `posts` | `App\Models\Social` | New |
| Comment | `comments` | `App\Models\Social` | New |
| Conversation | `conversations` | `App\Models\Messaging` | New |
| Message | `messages` | `App\Models\Messaging` | New |
| AiInsight | `ai_insights` | `App\Models\AI` | New |
| AiUsageLog | `ai_usage_logs` | `App\Models\AI` | New |
| CreatorApplication | `creator_applications` | `App\Models\Creator` | New |
| CreatorProfile | `creator_profiles` | `App\Models\Creator` | New |
| Book | `books` | `App\Models\Creator` | New |
| BookChapter | `book_chapters` | `App\Models\Creator` | New |
| Plan | `plans` | `App\Models\Commerce` | New |
| Subscription | `subscriptions` | `App\Models\Commerce` | New |
| Product | `products` | `App\Models\Commerce` | New |
| ProductVersion | `product_versions` | `App\Models\Commerce` | New |
| Purchase | `purchases` | `App\Models\Commerce` | New |
| Report | `reports` | `App\Models\Moderation` | New |
| ModerationAction | `moderation_actions` | `App\Models\Moderation` | New |
| AccountAppeal | `account_appeals` | `App\Models\Moderation` | New |

## Domain reference

Each row lists relation methods, query scopes and explicit casts. Relationship signatures in the model classes specify cardinality, target and foreign keys.

### Account

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| User | identities, settings, usernameRecords, dataExports, securityEvents, avatarMedia, coverMedia, mediaAssets, trackers, interests, followedTrackers, posts, comments, followers, following, followerRelationships, followingRelationships, reactedPosts, savedPosts, blockedUsers, blockedByUsers, conversations, sentMessages, aiInsights, aiUsageLogs, subscriptions, creatorApplications, creatorProfile, purchases, reminders, submittedReports, accountAppeals | active, suspended, banned, verified, publicAccounts | password (hashed), date_of_birth (date), email_verified_at (datetime), external_links (array), profile_preferences (array), verification_expires_at (datetime), username_changed_at (datetime), terms_accepted_at (datetime), privacy_acknowledged_at (datetime), deactivated_at (datetime), deletion_requested_at (datetime) |
| UserIdentity | user | — | — |
| UserSetting | user | — | notification_preferences (array), onboarding_state (array), ai_consent_at (datetime) |
| UsernameRegistry | user | — | reserved_until (datetime) |
| DataExport | user, fileMedia | pending, completed, expired | expires_at (datetime), completed_at (datetime) |

### Admin

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| Admin | twoFactor, securityEvents, auditLogs, updatedSettings, reviewedCreatorApplications, reviewedProductVersions, reviewedReports, moderationActions, revokedModerationActions, reviewedAppeals | active, inactive, superAdmins, ordinaryAdmins | password (hashed), is_active (boolean), last_login_at (datetime) |
| AdminTwoFactor | admin | — | encrypted_secret (encrypted), recovery_code_hashes (array), confirmed_at (datetime), last_used_time_step (integer) |
| AuditLog | actor | — | before_data (array), after_data (array), occurred_at (datetime) |
| SystemSetting | updatedBy | — | value (json) |

### Security

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| SecurityEvent | user, admin | forUsers, forAdmins, ofType | metadata (array), occurred_at (datetime) |

### Tracking

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| Category | trackers, interestedUsers | active, inactive | is_active (boolean) |
| Tag | trackers | active, inactive | is_active (boolean) |
| Tracker | user, category, coverMedia, tags, entries, habitRules, statusEvents, followers, reminders, aiInsights, books | active, completed, archived, notArchived, journeys, habits, shared, privateTrackers | start_date (date), target_date (date), completed_at (datetime), completed_on (date), archived_at (datetime), show_private_activity (boolean) |
| HabitRuleVersion | tracker | effectiveOn | weekdays (array), target_count (integer), effective_from (date), effective_to (date) |
| TrackerStatusEvent | tracker | — | occurred_at (datetime), effective_date (date) |
| Entry | tracker, attachments, post | shared, privateEntries, streakEligible | activity_date (date), original_local_date (date), duration_minutes (integer), streak_eligible (boolean) |
| Reminder | user, tracker | active, due | schedule (array), next_run_at (datetime), last_sent_at (datetime), is_active (boolean) |

### Media

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| MediaAsset | uploader, entryAttachments, postAttachments, messageAttachments | ready, pending, processing, failed | size_bytes (integer) |
| EntryMedia | entry, mediaAsset | — | sort_order (integer) |
| PostMedia | post, mediaAsset | — | sort_order (integer) |

### Social

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| UserFollow | follower, followedUser | pending, accepted | accepted_at (datetime) |
| Post | author, entry, attachments, comments, rootComments, reactedUsers, savedByUsers, sharedMessages | published, unpublished, removed, standalone, entryLinked | published_at (datetime), unpublished_at (datetime) |
| Comment | author, post, parent, replies | rootComments, repliesOnly | deleted_at (datetime) |

### Messaging

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| Conversation | creator, recipient, participants, messages, latestMessage | pending, accepted, declined, direct | accepted_at (datetime) |
| Message | conversation, sender, mediaAsset, sharedPost, sharedTracker | textMessages, imageMessages, linkMessages, ofType | deleted_at (datetime) |

### AI

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| AiInsight | user, tracker | pending, processing, completed, failed, ofType | period_start (date), period_end (date), result (array), generated_at (datetime) |
| AiUsageLog | user | completed, failed, forProvider, forFeature | input_tokens (integer), output_tokens (integer), estimated_cost (decimal:6), duration_ms (integer) |

### Creator

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| CreatorApplication | user, reviewer | pending, approved, rejected, withdrawn | evidence (array), reviewed_at (datetime) |
| CreatorProfile | user, books, products | active, suspended, revoked | approved_at (datetime) |
| Book | creatorProfile, sourceTracker, chapters, coverMedia, pdfMedia, products | drafts, generating, ready, failed | source_manifest (array), revision (integer), exported_revision (integer), exported_at (datetime) |
| BookChapter | book | ordered | sort_order (integer) |

### Commerce

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| Plan | subscriptions | active, inactive, free | price (decimal:3), feature_limits (array), is_active (boolean) |
| Subscription | user, plan | demo, effectiveAt, expired, cancelled | starts_at (datetime), ends_at (datetime), cancelled_at (datetime), is_demo (boolean) |
| Product | creatorProfile, book, coverMedia, versions, latestApprovedVersion | drafts, published, unpublished, suspended, ofType | — |
| ProductVersion | product, fileMedia, coverMedia, reviewer, purchases | drafts, pendingReview, approved, rejected, withdrawn | version_number (integer), price (decimal:3), reviewed_at (datetime), submitted_at (datetime) |
| Purchase | buyer, productVersion | completed, revoked, demo | price_at_purchase (decimal:3), is_demo (boolean), purchased_at (datetime), revoked_at (datetime) |

### Moderation

| Model | Relationships | Scopes | Casts |
| --- | --- | --- | --- |
| Report | reporter, reviewer, reportable, moderationActions | pending, underReview, resolved, dismissed, urgent | evidence (array), reviewed_at (datetime), resolved_at (datetime) |
| ModerationAction | report, admin, revokedBy, target, appeals | effectiveAt, expired, revoked, ofType | starts_at (datetime), ends_at (datetime), revoked_at (datetime) |
| AccountAppeal | user, moderationAction, reviewer | pending, underReview, approved, rejected, withdrawn | reviewed_at (datetime), resolved_at (datetime) |

## Relationship and security decisions

- Composite-key tables use belongsToMany in both directions. Interests, tracker tags, tracker follows, reactions, saves and blocks record pivot timestamps. Reactions expose type. Account follows expose accepted_at and status and filter to accepted; pending rows are accessible through the UserFollow model. Conversation membership exposes joined_at and last_read_message_id without pivot timestamps.
- User and Admin remain separate Authenticatable providers with Notifiable. Username availability, minor privacy, media delivery, message authorization, purchase access and moderation decisions still require application policies. Comment and Message alone use SoftDeletes. Latest conversation message follows the greatest visible message ID. Latest approved edition selects the greatest approved version number inside the aggregate query.
- Report and ModerationAction accept nine server-defined resource aliases. The global morph map also has admin for notifications. The moderation models reject admin and arbitrary class names. Inspected notifications, personal access tokens, reports and actions before enabling aliases; all four were empty. Global enforced morph mapping remains off. Review existing FQCN recipient rows before deployment to a different database.
- Effective periods use an inclusive start and exclusive end, with immediate cutoff at recorded cancellation. Tracker completion includes archived completions; active excludes archived records. Warnings do not count as effective restrictions. Current PDF requires an asset, completed export and matching revisions. Helpers for account age and status describe eligibility inputs. Use policies for authorization.
- Editable fields use explicit fillable lists. Sensitive records inherit the fully guarded Eloquent default. Existing SecurityEvent maintains its trusted authentication writer. Audit actors, server timestamps, review decisions, lifecycle and purchase fields require explicit assignment. Generic serialization hides credentials, private dates, security metadata, report evidence, AI results, message content, internal media paths and encrypted TOTP material. Use explicit API resources for authorized field selection.
- User retains its UserFactory mapping. Domain factories can follow Laravel namespace discovery. Framework sessions, password resets, queue/cache tables, migrations, Sanctum tokens, job batches and database notifications use Laravel facilities. Dashboard code can eager-load permitted relationships, use withCount, select and paginate.
- Verified the actual 57-table schema and unchanged authentication routes. In a disposable migrated MariaDB database the seven Laravel tests passed with 40 assertions. Exercised alias resolution, blocking admin as a target, asymmetric follows, reaction attributes, soft deletion, age checks, temporal bounds and approved version selection. Isolated HTTP login, TOTP and authenticated identity passed. No development fixtures or migrations were applied.
