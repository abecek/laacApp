# Logging

Operational logging is a first-class subsystem, not scattered `Log::` calls. Application workflows write through
context-specific loggers that share one prefix format, one correlation source, and one set of secret-handling rules.

## Principles

- A workflow logs through its context logger, never through the `Log` facade directly.
- Every entry carries the OS process ID and the request correlation ID.
- Log messages are stable, machine-greppable event names, not prose.
- Passwords, hashes, raw tokens, ciphertext, API keys, database credentials, and session identifiers never reach a log.
- User-supplied identifiers used in rejected or neutral lookups are hashed before they are written.

## Channels

Each context owns a dedicated channel with an independently configurable level. Two channels rotate daily and own an
application-level retention setting: security operations, because anonymous CSP input creates a different capacity
risk, and game account operations, because cross-database credential work must stay readable per day. The remaining
context channels use `single` and rely on external rotation.

| Channel                  | File                                                  | Driver   | Default level | Written by                    |
| ------------------------ | ----------------------------------------------------- | -------- | ------------- | ----------------------------- |
| `accounts`               | `storage/logs/accounts.log`                           | `single` | `info`        | `AccountActivityLogger`       |
| `admin`                  | `storage/logs/admin.log`                              | `single` | `info`        | `AdminActivityLogger`         |
| `support_operations`     | `storage/logs/support-operations.log`                 | `single` | `info`        | `SupportOperationsLogger`     |
| `content_operations`     | `storage/logs/content-operations.log`                 | `single` | `info`        | `ContentOperationsLogger`     |
| `stripe_operations`      | `storage/logs/stripe.log`                             | `single` | `warning`     | `StripeOperationsLogger`      |
| `game_sync_operations`   | `storage/logs/game-sync-operations.log`               | `single` | `info`        | `GameSyncOperationsLogger`    |
| `game_account_operations`| `storage/logs/game-account-operations-YYYY-MM-DD.log` | `daily`  | `info`        | `GameAccountOperationsLogger` |
| `security_operations`    | `storage/logs/security-operations-YYYY-MM-DD.log`     | `daily`  | `warning`     | HTTP and credential integrity |

```dotenv
ACCOUNTS_LOG_LEVEL=info
ADMIN_LOG_LEVEL=info
SUPPORT_OPERATIONS_LOG_LEVEL=info
CONTENT_OPERATIONS_LOG_LEVEL=info
STRIPE_OPERATIONS_LOG_LEVEL=warning
GAME_SYNC_OPERATIONS_LOG_LEVEL=info
GAME_ACCOUNT_OPERATIONS_LOG_LEVEL=info
GAME_ACCOUNT_OPERATIONS_LOG_RETENTION_TIME=30d
SECURITY_OPERATIONS_LOG_ENABLED=true
SECURITY_OPERATIONS_LOG_LEVEL=warning
SECURITY_OPERATIONS_LOG_RETENTION_TIME=14d
```

`SECURITY_OPERATIONS_LOG_ENABLED=false` swaps the channel for a null Monolog handler rather than removing the calls, so
disabling the file never changes application control flow.

`SECURITY_OPERATIONS_LOG_RETENTION_TIME` accepts an integer from 1 to 3650 and defaults to 14. Invalid retention fails
application bootstrap instead of silently leaving anonymous-input logs unbounded.

Laravel's own `LOG_CHANNEL`/`LOG_STACK` remain separate and handle framework and exception logging.

## Correlation

`AssignCorrelationId` middleware resolves a correlation ID per HTTP request:

- a trusted inbound `X-Correlation-Id` header is reused when it matches `^[A-Za-z0-9._:-]{8,128}$`;
- otherwise a new ULID is generated;
- the value is exposed through `CorrelationContext`, set as the `correlationId` request attribute, and echoed in the
  `X-Correlation-Id` response header;
- the context is cleared in a `finally` block so a long-running PHP worker cannot leak the previous request's ID.

The pattern deliberately rejects empty, oversized, and path-like header values so an attacker cannot inject log
structure or filesystem-looking values through the header.

The correlation ID is **not** the OS process ID. Both are logged, and confusing them defeats the purpose of tracing a
single request across channels.

## Entry Format

`DomainActivityLogger` is the shared base. Concrete loggers supply only a channel name and a logger name; the base owns
formatting.

```text
ACCOUNTS_LOGGER[pid: 1234, correlationId: 01JB…, userId: 42]: public_user.login_succeeded
```

The prefix contains `pid`, `correlationId`, and — when resolvable — `userId`, followed by any additional context key
ending in `Id`. Identifier-like scalars are promoted into the prefix; every other context value stays in the structured
JSON context alongside an `event` key holding the event name. `userId` resolves from the authenticated guard first and
falls back to an explicit `userId` context value, so scheduler and command-driven events remain attributable.

`hashIdentifier()` produces a lowercased, trimmed SHA-256 digest for identifiers that must be correlated but not
stored — for example the submitted address of a login attempt against a non-existent account.

## Event Catalog

Event names are `context.subject_action`. The current set:

**`accounts`** — `public_user.registered`, `.login_succeeded`, `.login_rejected`, `.logout`, `.profile_updated`,
`.email_verified`, `.email_verification_sent`, `.email_verification_resend_requested`, `.password_change_requested`,
`.password_changed`, `.password_reset_requested`, `.password_reset_completed`, `.game_account_reconstructed`, `.email_change_requested`,
`.email_change_confirmed`, `.email_change_cancelled`, `.email_change_reported`, `.recovery_key_generated`,
`.recovery_key_change_requested`, `.recovery_key_change_activated`, `.recovery_key_change_cancelled`,
`.recovery_key_change_reported_not_requested`, `.recovery_key_change_activation_batch_finished`,
`.two_factor_state_changed`, `.two_factor_recovery_codes_regenerated`, `.two_factor_recovery_code_used`,
`.two_factor_reset_requested`, `.two_factor_reset_cancelled`, `.two_factor_reset_completed`,
`.required_agreements_accepted`, `.optional_agreement_preference_updated`. Error level:
`.email_change_confirmation_failed`, `.email_change_notification_failed`, `.password_change_confirmation_failed`,
`.password_reset_page_failed`, `.recovery_key_change_activation_failed`, `.two_factor_notification_failed`,
`.two_factor_reset_activation_failed`.

**`admin`** — `admin_user.created`, `.updated`, `.activated`, `.activation_failed`, `.activation_email_sent`,
`.activation_email_resent`, `.login_succeeded`, `.roles_updated`, `.access_denied`, `.two_factor_state_changed`,
`.two_factor_recovery_codes_regenerated`, `.two_factor_recovery_code_used`, `.two_factor_emergency_reset`;
`public_user.two_factor_reset`; `admin_role.created`, `.updated`, `.deleted`, `.permissions_updated`.

**`support_operations`** — `support_tickets.auto_close_resolved_ticket_closed`,
`.auto_close_resolved_batch_finished`, `.attachment_retention_applied`, `.attachment_retention_batch_finished`. Error
level: `.auto_close_resolved_ticket_failed`, `.auto_close_resolved_command_failed`, `.attachment_retention_failed`,
`.attachment_retention_file_missing`, `.attachment_retention_command_failed`.

**`stripe_operations`** — `stripe.api_failed`, `.connection_test_failed`, `.provider_failed`, `.settlement_blocked`,
`.webhook_rejected` and
`.webhook_dispatch_failed`. Rejection messages are limited to one per mode and error code per minute. Context uses safe
payment, event and request identifiers and error codes. Signing secrets, API keys, raw payloads and card data are excluded.

**`content_operations`** — `content_publication.due_entry_published`, `.due_batch_finished`;
`content_sitemap.generated`; `content_media.orphan_deleted`, `.orphan_cleanup_batch_finished`, `.asset_purged`,
`.asset_purge_batch_finished`. Error level: `content_publication.due_entry_failed`, `.due_command_failed`,
`content_sitemap.generation_failed`, `content_media.asset_storage_failed`, `.asset_purge_failed`,
`.orphan_deletion_failed`, `.orphan_cleanup_command_failed`, `content_editor.payload_nesting_rejected`.

**`security_operations`** — human-challenge rejection (`warning`) and provider-unavailable (`error`) entries carrying
purpose, provider error codes, response action, and hostname. It also records sanitized CSP violation batches at
`warning`: directive names, origins, disposition, status, and bounded line/column numbers only. Challenge tokens,
provider secrets, full CSP document/source/blocked URLs, paths, queries, referrers, original policies, and script
samples are never included. Recovery-key lookup integrity warnings contain only the record type/ID and bounded
candidate counts. Raw recovery keys, bcrypt hashes, HMAC digests, key IDs, and lookup peppers are excluded.

**`game_sync_operations`** — `game_driver.resolution_failed`, plus `game_sync.started`, `.completed`, and `.failed`.
Entries carry the internal run ID where applicable, driver key, dataset/mode, bounded counters, safe failure category,
and exception class. They never include cursors, source rows, SQL, database hosts, usernames, passwords, DSNs, SSH
material, raw exception messages, stack traces, or previous exceptions.

Character bulk updated counters include skill-only changes. Skill values and progress remain projection data and are
not added to operational log context. Dry-run skill validation/comparison creates no durable run or publication.

**`game_account_operations`** — synchronous provisioning, pending-credential activation, and linked email/password
operation start, completion, and failure events, plus `game_account.reconstruction_import_completed`,
`game_account.reconstruction_links_sent`, and the error-level `game_account.reconstruction_partial_commit`. The import entry carries the server, driver, and profile identifiers, whether the run was a
dry run, and bounded counters only; engine account identifiers and imported addresses are excluded because a legacy
import touches the whole player base at once. The delivery entry carries selected, sent, failed, and swept counts. The
partial-commit entry is the operator's only signal that an engine password was changed without a LAAC identity being
created, and carries the operation, record, and server identifiers plus the exception class. Every import also owns a
durable `game_account_operations` row (`prepared` to `completed` or `failed`), including dry runs; the file entry is
supplementary and a logger outage cannot reverse committed domain state. Entries carry an opaque operation UUID, LAAC user ID,
server/driver/profile identifiers, operation type,
safe failure category, and duration. They never include plaintext passwords, engine password hashes, account emails,
external account IDs, SQL, hosts, credentials, or raw exception messages. The channel rotates daily and retains 30 days
by default through `GAME_ACCOUNT_OPERATIONS_LOG_RETENTION_TIME`.

## Game integration journals

These private database journals complement file logs:

Guild runtime source evidence additionally lives in TFS `laac_bridge_guild_executions` and
`laac_bridge_guild_notifications`, correlated by command ULID. `runtime_pending` means SQL committed but native
refresh is unconfirmed; notification failures use bounded `guild.notify.v2` console codes, never raw payloads.

| Journal | Recorded context |
| --- | --- |
| `game_bridge_operations` | Immutable command identity/payload, source result codes, delivery attempts and local finalization |
| `guild_operations` | Guild action, actor/target IDs, before/after data and related request/bridge IDs |
| `guild_lifecycle_operations` | Durable transfer/succession/dissolution consent, due time, source evidence and result |
| `guild_invitation_mail_outbox` | Private invitation recipient binding and sent/discarded delivery timestamps |
| `house_outbid_mail_outbox` | Private outbid recipient/amount snapshots and sent/discarded delivery timestamps |
| `guild_activity_outbox` | Immutable public guild event payload, bridge command ID and delivery/discard outcome |
| `game_account_ban_operations` | Ban action, actor/user/link IDs, reason, before/after fingerprints and processing state |
| `game_character_kick_operations` | Explicit kick actor/reason, target source IDs, bridge command and confirmed/skipped outcome |

Bridge-backed ban intents additionally retain `enforcement_state` and structured `enforcement_result`: source ban
commit and runtime teleport/save/kick are separate outcomes. The bridge journal's private ban payloads require ban
view permission as well as technical status access. Retain source `laac_bridge_account_executions` rows and session
captures with their command receipts; pruning/resetting them can destroy replay protection.

Guild admission events use `guild_join_{requested|confirmed|rejected}`. Member events use
`guild_member_{leave|kick|promote|demote}_{requested|completed|rejected}`. System recruitment closures emit
`recruitment_superseded` or `recruitment_expired`, with reason, origin, previous/new state and optional destination
guild; they do not invent a user/admin actor. See [recruitment](guild-recruitment-lifecycle.md) for transition semantics
and [bans](bans.md) for ban-journal retention and recovery.

Lifecycle transitions use `guild_{transfer|succession|dissolve}_{transition}` in Guild Operations, linked by
`lifecycle_id` and `bridge_id`. See [lifecycle evidence/recovery](guild-leadership-and-deletion.md#scheduling-evidence-and-recovery).

TFS bridge errors go to engine stdout with `[COMMAND_ULID][LAAC bridge][ERROR]`, or `[bridge]` before command selection.
Retain stdout via the TFS service manager. See [source logging](../integrations/tfs/README.md#source-error-logging)
for error codes, redaction and retention. No source credentials, raw SQL or uploaded binaries belong in these logs.
War command handlers also emit `[COMMAND_ULID][LAAC bridge][INFO] operation=guild.war.start.v1 code=war_started`
or the corresponding end result (`war_ended`, `war_already_ended`). Source rejections log their actual rejection
code. Success is logged only after reading a confirmed terminal acknowledgement, not merely after a successful
SQL CALL. Normal queued retries do not print a success message every tick. These logs do not require debug mode.
Automatic war endings also log after native refresh and saved runtime evidence, including frag/time limits and
war-aware dissolution. Example: `[deadline:3][LAAC bridge][INFO] operation=guild.war.end.v1 code=war_ended
war_id=3 reason=time_limit outcome=two score=0:5`. The prefix identifies the originating deadline, death,
command or dissolution. Already-refreshed wars are not replayed into stdout on subsequent ticks or deployment.
Console output is best-effort diagnostics, not a transactional audit: a crash between saved refresh evidence and
printing can omit a line. The immutable SQL terminal receipt remains authoritative.

## Database-Backed Admin Audit

File logs are for operators; the admin panel additionally records an immutable audit trail in
`admin_user_activity_events` through `RecordAdminUserActivity`. Each row holds the actor, a typed
`AdminUserActivityType`, an optional polymorphic target, sanitized context, and **hashed** `ip_address_hash` /
`user_agent_hash` rather than raw values.

`AdminActivityContextSanitizer` enforces the context payload with two independent gates:

1. an explicit allowlist of permitted keys (`changed_fields`, `from_status`/`to_status`, `role_keys`, `reason`,
   `target_public_user_id`, media metadata, and similar);
2. a forbidden-substring check on key names (`email`, `password`, `remember_token`, `secret`, `token`, `two_factor`)
   that rejects a key even if a future allowlist entry is too broad.

Values must be scalars or flat scalar lists. Nested arrays, models, and full payloads are dropped rather than
truncated. Content bodies are explicitly excluded from audit context. Admin MFA audit rows record only the semantic
operation and target identity; TOTP secrets, current codes, recovery codes, recovery-code hashes, and QR payloads are
never accepted as context.

Super-admin game database diagnostics use `game_database.ssh_tunnel.tested` and
`game_database.connection.tested`. Their allowlisted context is limited to `result`, `transport`, `failure_category`,
and `duration_ms`. SSH/database hosts, usernames, passwords, DSNs, secret-file paths, private keys, passphrases,
`known_hosts`, and raw driver exceptions are excluded.

When adding an audit event, add the key to the allowlist deliberately and keep the payload small enough to read in a
grid column.

## Snapshot Operations

Guild and war publications use the `guilds` and `guild_wars` datasets; account-ban publications use `account_bans`.
They share the game-sync event format and run/checkpoint journals rather than separate feature log channels.

Death synchronization uses the same game sync events with dataset `deaths` and mode `snapshot`.
It records bounded counts and safe failure categories; source names, SQL, and attacker details are not logged.
Successful replacement counts the published rows rather than distinct newly observed deaths.

Online snapshot synchronization uses `game-sync-operations.log` and the existing `game_sync.started`,
`game_sync.completed`, and `game_sync.failed` events. Context contains run ID, dataset, mode, counters, and safe failure
categories, not source rows or raw database errors. An unavailable log sink does not invalidate a committed online
publication or override its recorded failure. Dry runs perform no persistence and do not create operation events.

## Adding a Logger

1. Extend `DomainActivityLogger` in the owning context under `app/Application/<Context>/`.
2. Implement `channelName()` and `loggerName()`; add the channel to `config/logging.php` with its own level variable.
3. Add one method per event with a stable `context.subject_action` name and a typed signature — callers must not build
   context arrays inline.
4. Document the channel, file, and events in this file.
5. Verify no argument can carry a secret; hash identifiers that need correlation without storage.

## Retention and Operations

The application rotates `security_operations` and `game_account_operations` daily and removes dated files beyond each
channel's configured retention. A legacy `storage/logs/security-operations.log` created before this change is not
deleted automatically. Production must still monitor available disk capacity and apply appropriate access control and
backup policy to security logs.

The other context files use `single` and require production rotation through logrotate or the platform equivalent.
Treat `accounts.log`, `admin.log`, `game-sync-operations.log`, `game-account-operations-*.log`, and all
`security-operations-*.log` files as security-relevant records.

Application-level retention exists for database records rather than files:

```dotenv
PLAYER_ACCOUNTS_ADVANCED_LOGIN_HISTORY_RETENTION_TIME=30d
ADMIN_SECURITY_LOGIN_HISTORY_RETENTION_TIME=30d
```

Scheduled tasks that write operational summaries are documented in [Deployment](deployment.md).

## Deferred Work

Character image changes have a dedicated local `character_image_audit` table for upload, owner removal and admin
removal, with actor IDs and timestamps. The modal reports caught operational failures through Laravel's exception
handler and shows sanitized messages. See [Character images](character-images.md) for transactional/file semantics.

- future game-facing channels for players, guilds, runtime writes, and mail;
- correlation propagation into queued jobs;
- database-backed log profiles and a read-only admin activity browser UI;
- database-backed `login.failed` and `access.denied` events with throttling or deduplication;
- structured JSON output for log shipping.
