# Mandatory U09 integration — Personal data export

U03 exports only currently eligible authored messages. Received-message copies are intentionally deferred by explicit product-owner decision. U03 must not be described as covering the complete approved message-export scope.

U09 must extend the existing `data_exports` table, `PreparePersonalExport`, `PersonalExportScope`, protected download, scope manifest and expiry/cleanup infrastructure. Do not create another export system.

Before enabling received-message export, implement the complete ordinary-user message-history authorization policy and integrate it into this export scope. Export selection never grants access that normal history authorization denies. Retain the U03 ownership and single-use/recent identity protections.

Required U09 integration/authorization tests:

- Current conversation membership and exact participant/recipient-copy ownership; exclude unrelated or malformed conversations even when IDs are known.
- Accepted, pending, declined, blocked, left/removed and deleted conversation/message states according to the approved U09 rules.
- Adult/minor and verification/privacy boundaries; current effective account and message moderation restrictions.
- Soft-deleted/tombstoned messages and inaccessible shared post/tracker references: no reconstruction of hidden bodies or expansion into unauthorized source content.
- No other users' private account details, credentials or private media metadata in JSON, CSV, filenames or notifications.
- Apply the same protected-media authorization as ordinary message delivery, including ownership, source permissions, processing state and revocation. Never authorize bytes merely from a media ID or uploader field.
- Recheck authorization before ZIP publication and protected download. Membership, privacy, moderation, deletion or media-access changes during queued generation and after completion must not leave a readable stale archive.
- Preserve free standard export, selected scopes, JSON/CSV, protected ZIP expiry, CSRF, rate limits, identity-proof binding and User/Admin session isolation.

The U03 regression cases for authored/received separation, unrelated conversations, deleted/restricted messages, blocked/age-ineligible conversations, restricted media and archive invalidation are mandatory retained coverage. Expand them using U09's canonical history policy rather than maintaining competing authorization rules.

This file records future requirements only. U09 messaging functionality has not started.
