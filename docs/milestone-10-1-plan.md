# Milestone 10.1 — Existing Game-Account Reconstruction

This is an implementation plan for work that has not started yet. It records agreed decisions and an
ordered execution sequence, in the same spirit as [Near-Term Roadmap](roadmap.md). It is not
reference documentation: once the milestone closes, fold its outcomes into the per-area documents
listed in [Phase 9](#phase-9--docs-closeout) and delete this file.

## Context

LAAC can only create *new* game accounts. When an installation is connected to an existing OTS,
every legacy engine account is unreachable: there is no `users` row, and normal registration
deliberately refuses to claim a pre-existing engine row (`TfsGameDriver::provision()` throws
`AccountNameTaken`), because a matching nickname, email, or password hash is not proof of ownership.
Four documents currently list this as not implemented: the Scope Boundary in
[Game account integration](game-account-integration.md), plus [Registration](registration.md),
[Auth model](auth-model.md), and [Security](security.md).

Milestone 10.1 adds the explicit, operator-driven path: import engine accounts into a neutral
pending table, mail one-time reconstruction links in bounded batches, and let the player set a new
password. Only then does LAAC create the identity, the neutral link, and overwrite the engine
password. Normal registration must still never be able to claim an old account.

## Locked decisions

1. **Duplicate engine emails** (case-insensitive): park *every* account in the group as a conflict.
2. **Privileged/administrative accounts**: the driver package decides. The canonical import DTO
   carries a neutral flag; the TFS profile maps `group_id` (tfs-0.4) or `type` (1.x) onto it. Core
   never learns TFS column names. Excluded by default.
3. **Engine email matching an existing unlinked LAAC user**: skip and report the count only.
4. **No usable email**: import and park as `no_contact`; never enqueue; visible in the grid.
5. **Using the link is proof of mailbox ownership**: the created user is `active` with
   `email_verified_at` set and the link goes straight to `active`. No second verification email.
6. **`users.nickname` = engine account name**; collision or invalid name parks the record.
7. **Admin panel**: grid with filters plus resend and revoke. No bulk operations.
8. **Link TTL is configurable, default 72 hours.** Installations that want the tighter exposure
   window documented in [Risks](#risks) can lower it; 24 hours matches the existing email-verification
   TTL.
9. **Link sending is scheduled but disabled by default.** `GAME_ACCOUNT_RECONSTRUCTION_ENABLED`
   defaults to `false`, so an operator imports, reviews conflicts, and only then enables delivery.
10. **No human challenge on the reconstruction form.** The protected-purpose allowlist covers
    *request* forms; token-consuming pages such as `verification.confirm` and `password.update` have
    none. Reconstruction is the second category and is already gated by a high-entropy token plus a
    rate limiter.

## Delivery

The nine phases ship as three sequential sub-milestones, each with its own commit and a passing
`bin/quality`:

| Sub-milestone | Phases | Delivers |
| --- | --- | --- |
| **10.1.1** | 1–2 | The `accounts.read.bulk` driver contract and its TFS implementation. No LAAC behaviour changes. |
| **10.1.2** | 3, 4, 5a | Persistence, configuration, the import command, and token issuance. Operator-facing, no public route. |
| **10.1.3** | 5b, 6–9 | The bounded send queue, the public completion flow, the registration guard, the admin panel, and the documentation closeout. |

Phase 5 is split across the last two sub-milestones because the emailed link needs a target: the
notification builds its URL from the public route added in phase 6, so delivery cannot ship before it.
10.1.2 therefore ends with token issuance and revocation, and 10.1.3 opens with the queue, the
notification, and the send command, which makes delivery testable end to end in one commit.

Phase 9 concentrates the documentation rewrite in 10.1.3, but 10.1.1 and 10.1.2 each ship
operator-visible surface — a capability that `game:driver:status` prints, new configuration keys, and
a new Artisan command. Leaving those undocumented across two commits would contradict the closeout
rule in `AGENTS.md`, so each sub-milestone also carries the narrow documentation entries that would
otherwise be wrong on the day it lands: the capability in the two driver documents for 10.1.1, and
the configuration keys plus command in `deployment.md` and `.env.example` for 10.1.2. The broad
rewrite — removing the not-implemented entries from four documents and deleting this file — stays in
10.1.3.

## Design resolutions

**Enumeration contract lives in `app/Domain/GameAccount/`.** Account capabilities are validated by
`GameAccountDriverContractValidator` against Domain interfaces; dataset readers are validated by
`GameDriverContractValidator` against Application interfaces. Account enumeration is on the account
side. `AGENTS.md` forbids `app/Domain` depending on another layer, so it cannot reference
`App\Application\GameDriver\Data\GameSyncCursorData` — introduce a Domain twin
`GameAccountCursorData`. The duplication is justified: sync cursors are persisted in
`game_sync_checkpoints` and resumed across runs, while import cursors live inside one command
invocation and are never persisted.

**Do not reuse `game_sync_runs` / `game_sync_checkpoints` / `GameSyncDataset`.** That machinery
models replace-the-world projection publication keyed by a two-case dataset enum, with
`CheckpointIncompatible` guards and an items-missing counter. Import is the opposite: a disappeared
engine account must never revoke a pending reconstruction, and per-record conflict reasons are the
entire operational value. Journal each run as one row in the existing `game_account_operations`
table under a new `operation_type = import`.

**Two new tables, with a separate token table.** Every token flow in LAAC uses a dedicated table
with a unique `token_hash` plus `expires_at`/`used_at`/`revoked_at`, issued as revoke-then-create.
Decision 7's resend action requires exactly that; a hash column on the parent row would make resend
destructive and lose send history. `support_ticket_guest_access_tokens` is the precedent for a token
hanging off a non-`User` row.

**Dedicated status enum.** `GameAccountLinkStatus` describes an existing link — there is none until
completion — and is already read by `ReconcileGameAccountLinks` and `ShowGameAccountsStatusCommand`.
Per-subject status enums are the established pattern (`EmailChangeRequestStatus`,
`PublicTwoFactorResetStatus`, `SupportTicketStatus`).

## Phase 1 — Driver enumeration contract

Create in `app/Domain/GameAccount/`:

- `GameAccountCursorData` — `final readonly`, `public string $value`, `MAX_LENGTH = 512`, throws
  outside 1..512. Mirrors `GameSyncCursorData`.
- `GameAccountImportRecordData` — `{string $externalAccountId, string $nickname, ?string $email,
  bool $privileged}`. **Do not overload `GameAccountRecordData`**: its `email` is non-nullable and it
  is the lookup/reconciliation DTO.
- `GameAccountBatchData` — `{list $accounts, ?GameAccountCursorData $nextCursor, bool $complete}`.
- `GameAccountBulkReaderInterface` —
  `readGameAccountBulkBatch(?GameAccountCursorData $cursor, int $limit): GameAccountBatchData`.

Create `app/Application/GameAccount/GameAccountBatchValidator.php` mirroring
`GameSyncBatchValidator::pagination()`: reject `count > limit`, reject a non-terminal batch whose
cursor is null or unchanged, reject empty or duplicate external IDs within a batch. It throws
`GameAccountOperationException` so the import command's error rendering matches the
`game:accounts:*` family. Cross-batch cursor-repeat detection stays in the orchestrator, as
`SynchronizeGameCharacters` already does with its seen-cursor set.

Modify:

- `app/Domain/GameDriver/GameDriverCapability.php` — add `AccountBulkRead = 'accounts.read.bulk'`.
- `app/Domain/GameAccount/GameAccountFailureCategory.php` — add `DriverApiIncompatible`.
- `app/Application/GameDriver/GameAccountDriverContractValidator.php` — sixth biconditional pair.
- `tests/Contracts/GameDriver/GameDriverContractTestCase.php` — extend the bounded-batch test with a
  `GameAccountBulkReaderInterface` block.

## Phase 2 — TFS driver enumeration

`packages/laac/tfs-game-driver/src/TfsAccountSchemaProfile.php` — add `privilegeColumn()`
(`group_id` for `Tfs04`, `type` for the other three), `privilegeThreshold()` (1 for all current
profiles, kept as a method so a future profile can differ), `isPrivileged(int $value): bool`, and
`selectColumns()` returning the identity columns plus the privilege column. The reader must never
select `password` or `secret`.

`packages/laac/tfs-game-driver/src/TfsGameDriver.php` — add the interface to the `implements` list
and `AccountBulkRead` to the capability literal; add `readGameAccountBulkBatch()` using keyset
pagination (`WHERE id > ? ORDER BY id ASC LIMIT ?`) on the read-only `game` connection — never
`OFFSET`. Map rows through a private `importRecordFromRow()` sibling of the existing
`recordFromRow()`, returning the email verbatim (normalization stays in core, matching how the
package already treats emails) and `null` when blank. Parse the incoming cursor with
`filter_var(..., FILTER_VALIDATE_INT)` and fail closed on garbage.

This is the first ordered and paginated query in the package; there is no existing `orderBy`,
`limit`, or cursor code to reuse.

## Phase 3 — Persistence and configuration

`app/Domain/GameAccount/GameAccountReconstructionStatus`: `Imported` (transient, never enqueued),
`Ready`, `Conflict`, `NoContact`, `Excluded`, `LinkSent`, `Expired`, `Completed`, `Revoked`.
`GameAccountReconstructionConflict`: `DuplicateEmail`, `EmailTaken`, `NicknameTaken`,
`NicknameInvalid`, `AlreadyLinked`.

`app/Domain/GameAccount/GameAccountReconstructionEligibilityPolicy` — a pure function of
already-computed booleans returning a status plus optional conflict reason. It takes booleans rather
than repositories, so it stays dependency-free and exhaustively table-testable, and rule precedence
lives in exactly one place.

`database/migrations/2026_08_08_000001_create_game_account_reconstruction_tables.php`, with
`protected $connection = 'app'`.

`game_account_reconstructions` carries the `server_key`/`driver_key`/`driver_profile` triple,
`external_account_id`, `account_name` plus `account_name_normalized`, nullable `email` plus
`email_normalized`, `privileged`, `status`, nullable `conflict_reason`, `imported_at`,
`last_imported_at`, nullable `link_sent_at`, `link_send_count`, nullable `completed_at`, nullable
foreign keys `user_id` and `game_account_link_id`, and nullable `revoked_at` plus
`revoked_by_admin_user_id`.

- `unique(['server_key','external_account_id'])` — the import idempotency key.
- Indexes on `['server_key','status','id']`, `['server_key','email_normalized']`,
  `['server_key','account_name_normalized']`, and `['status','link_sent_at']`. The account-name index
  is non-unique on purpose: a driver returning a duplicate name must produce a conflict row, not a
  database-level crash.

`game_account_reconstruction_tokens` carries `reconstruction_id`, `token_hash` string(64) unique,
`expires_at`, `used_at`, `revoked_at`, and the usual active composite index. **Use explicit short
foreign-key and index names** — `foreignId('game_account_reconstruction_id')->constrained()`
generates a 74-character constraint name and fails on MariaDB's 64-character limit.

Models live under `app/Models/GameAccount/` with `protected $connection = 'app'`, enum casts,
`$hidden = ['token_hash']`, and `@property` blocks matching `UserGameAccountLink`.

Modify `app/Domain/GameAccount/GameAccountOperationType.php` to add `Import` and `Reconstruct`.
Extend `config/game-account.php` with a `reconstruction` block (`enabled`, `schedule`,
`lock_seconds`, `import_batch_size`, `send_batch_size`, `max_send_attempts`, `token_ttl_hours`) and
bounded accessors on `GameAccountConfiguration`, all reached from `ensureIsValid()`.
**Pin `GAME_ACCOUNT_RECONSTRUCTION_ENABLED=false` in `phpunit.xml`** — there is no `.env.testing`,
so the suite would otherwise inherit the developer's local `.env`.

## Phase 4 — Import

`app/Application/GameAccount/ImportExistingGameAccounts.php`, `Data/GameAccountImportResult.php`,
`GameAccountImportLock.php` (keyed `game-account-import:{serverKey}`, mirroring `GameSyncLock`), and
`app/Console/Commands/GameAccount/ImportGameAccountsCommand.php` exposing
`game:accounts:import {--dry-run}`.

Two stages inside one locked run:

1. **Streaming enumeration** — walk the driver cursor, validate each batch, and `updateOrCreate` on
   `(server_key, external_account_id)` inside a per-batch transaction. Everything lands as
   `Imported`.
2. **Chunked classification** — `chunkById` over `Imported` rows; per chunk run three set lookups
   (`whereIn` over the chunk's normalized emails and names) for the duplicate group, the
   `users.email` match, and the `users.nickname` match, then delegate to the domain policy.

Chunking keeps memory flat — a server with a million accounts would otherwise exhaust the CLI
`memory_limit` — and keeps duplicate detection exact rather than probabilistic. The transient
`Imported` status is what makes a crashed run safe: leftovers are visible in the grid, are never
enqueued, and are re-classified by the next run.

Re-run semantics: `Completed` and `Revoked` are terminal and only get `last_imported_at` bumped.
`LinkSent` is left alone, because completion-time preflight is authoritative — **except** when it
enters a newly discovered duplicate-email group, where decision 1 applies literally and its
outstanding tokens are revoked. Every other status resets to `Imported` and is re-classified, which
is how a conflict clears itself once the operator fixes the engine data. Rows not observed during a
run are never deleted, so a driver fault cannot wipe operator state.

Decision 3 in practice: a transient `Imported` row whose email matches an existing LAAC user is
deleted and counted, so no LAAC address is duplicated into a second table. A row that was already
`Ready` from an earlier run is instead demoted to `Conflict/EmailTaken`, because it cannot be
silently removed after the operator has seen it.

The command exits `SUCCESS` unless the run itself failed. This deliberately differs from
`game:accounts:reconcile`, which fails when anything requires attention: import conflicts are a
normal steady state on a real server, and a scheduled command that always exits non-zero trains
operators to ignore it. Conflicts are reported in the summary table instead.

## Phase 5a — Token issuance (10.1.2)

`CreateGameAccountReconstructionToken` uses `bin2hex(random_bytes(32))`, exposes a public
`hashToken()` returning `hash('sha256', ...)`, revokes active tokens and creates the new one inside
one transaction, and returns a `Created…` DTO. Exactly one link may be usable per record, so issuing
revokes the previous one; `revokeActiveTokens()` is public because import reuses it when a newly
discovered address conflict makes an already-delivered link unsafe.

## Phase 5b — Bounded send queue (10.1.3)

Alongside the public flow:
`SendGameAccountReconstructionLinks`, a `GameAccountReconstructionLinkNotification` (`final`,
`Queueable`, `#[SensitiveParameter]` raw token, `__()` strings, URL built with `public_route()` in a
private method — the `PublicTwoFactorResetRequestedNotification` convention), and
`SendGameAccountReconstructionLinksCommand`.

Selection mirrors the bounded batch in `ReconcileGameAccountLinks`: status in `Ready`/`Expired`,
`link_send_count` below `max_send_attempts`, nulls-first ordering on `link_sent_at`, and a
`send_batch_size` limit. `link_sent_at` is bumped even when mail delivery fails, so one bad address
cannot starve the batch. An expiry sweep runs first, moving stale `LinkSent` rows to `Expired`.

Mail is sent **after** the token transaction commits, to an on-demand notifiable
(`Notification::route('mail', $email)`) because no `User` exists yet, and because holding an
application transaction open across SMTP is unacceptable. Schedule the command in
`routes/console.php` behind the configuration guard with `->withoutOverlapping()`, matching the
existing reconciliation block.

## Phase 6 — Public completion flow

`app/Application/GameAccount/CompleteGameAccountReconstruction.php`, ordered across the two
databases.

**A. Preflight** — read-only, no journal row yet. Rate-limit on the token hash; resolve the token by
`token_hash` plus unused and unrevoked, checking expiry *separately* so the page can distinguish
expired from invalid; require `status === LinkSent`; require the active driver's key and profile to
match the row and to declare `AccountPasswordChange` and `AccountLookup`; validate the submitted
password; then **re-check LAAC uniqueness and the engine record now**. Any failure parks the row as
`Conflict` and revokes the token. This closes the window where an operator renamed or repurposed the
engine account after the link was mailed.

**B. Journal**, committed before the engine write: `operation_type = reconstruct`,
`status = prepared`, `user_id = null`. The idempotency key is
`hash('sha256', implode('|', [type, serverKey, driverKey, driverProfile, reconstructionId, tokenId]))`.
It cannot contain a LAAC user id, because none exists yet; it is stable across a retry of the same
link, distinct for a resent link, and contains no secret. It **deliberately excludes the password**,
unlike `ProvisionGameAccountForUser::registrationIdempotencyKey()`, because the whole point of
reconstruction is that the player chooses a new password and may legitimately retry with a different
one.

On resume from an existing `game_committed` row, **re-run the engine write**. This is a deliberate
divergence from `ProvisionGameAccountForUser`, which skips it: `provision()` inserts a row and must
not insert twice, whereas `updateGameAccountPassword()` is an idempotent overwrite. Skipping it would
let a resumed attempt store password B in LAAC while the engine still holds password A. State this
in the class PHPDoc.

**C. Engine write**, outside every application transaction, then `status = game_committed`. On
failure the reconstruction row stays `LinkSent` with the token unused, so the same link can be
retried.

**D. LAAC identity**, inside `connection('app')->transaction()`: re-read the row with
`lockForUpdate()` and re-assert `LinkSent` to guard a concurrent double submit; create the `User`
with `status = active`, `email_verified_at = now()`, the **normalized** email, and null
`country_code`/`gender` (both columns are nullable); create the link directly as `active`; mark the
token used and revoke its siblings; mark the row `Completed`; complete the journal row.

**After commit**, log only. **Do not dispatch `PublicUserRegistered`** — `AppServiceProvider` wires
it to `SendPublicUserEmailVerificationListener`, which would send exactly the second verification
email that decision 5 forbids. Do not auto-login; redirect to the login page so the existing
agreement gate collects agreements normally.

Two single-action controllers extending `PublicThemeController` (GET renders, POST mutates) plus a
theme page, with `PublicPasswordResetShowController`/`PublicPasswordResetController` as the template.
Register the routes inside the shared public-routes closure in `routes/web.php` so both the
unprefixed and `localized.` groups get them, keyed by token hash rather than route-model binding so
no enumerable identifier is exposed.

## Phase 7 — Registration guard

`app/Application/Auth/Validation/PublicUserRegistrationValidator.php` — reject a nickname or email
belonging to a non-terminal reconstruction row for the active `server_key`, with field-scoped
messages.

This closes a real gap. Today the only thing preventing normal registration from claiming an old
account is the driver's engine-side name and email check, which is bypassed entirely when
`GAME_ACCOUNT_INTEGRATION_ENABLED=false`.

## Phase 8 — Admin panel

Add `AdminPermissionKey` cases `game.accounts.reconstruction.view` and
`game.accounts.reconstruction.manage`, seeded through `AdminPermissionSeeder::permissions()`; add
`AdminUserActivityType` cases for link-resent and revoked; add the Application actions
`ResendGameAccountReconstructionLink` and `RevokeGameAccountReconstruction`; add a Filament resource
under `app/Filament/Resources/GameAccountReconstructions/` with list and view pages, status and
conflict filters, two confirmed record actions, an explicitly empty bulk-action list, and
`canCreate`/`canEdit`/`canDelete` returning `false`. Extend `ShowGameAccountsStatusCommand` with
reconstruction counts per status.

**Add the new context keys to `AdminActivityContextSanitizer::ALLOWED_KEYS`**, and keep every key
free of the substrings `email` and `token`: `FORBIDDEN_KEY_PARTS` is a silent substring match, so a
key such as `reconstruction_token_id` would be dropped with no error and no log.

## Phase 9 — Docs closeout

[Game account integration](game-account-integration.md) — its Scope Boundary must stop saying it
does not import pre-existing game accounts; [Registration](registration.md),
[Auth model](auth-model.md), [Security](security.md), and [Admin](admin.md) — remove the
import/reconstruction entries from their not-implemented and deferred lists;
[Near-Term Roadmap](roadmap.md) — remove the 10.1 section;
[Game driver architecture](game-driver-architecture.md) and
[Game driver development](game-driver-development.md) — the new capability and why account contracts
live in Domain while dataset readers live in Application; [Logging](logging.md) — the new events;
[Deployment](deployment.md) — the two commands, the schedule, the configuration keys, and the
operator runbook; [Functional testing](functional-testing.md) — the new manual scenarios; and
`packages/laac/tfs-game-driver/README.md`. Write them in present tense, not as changelog narration.

Delete this planning file as part of the same closeout.

## Verification

Verify each phase independently, then run `bin/quality` (Pint, PHPStan, PHPMD, PHPUnit).

Feature tests, flat under `tests/Feature/`:

- `GameAccountReconstructionImportTest` — every classification branch; deletion and counting of
  existing-LAAC-email rows; a re-run leaves terminal rows untouched and clears a fixed conflict;
  `--dry-run` writes nothing; a missing capability and malformed batches fail closed; a crashed run
  leaves non-enqueueable `Imported` rows.
- `GameAccountReconstructionLinkDeliveryTest` — only `Ready` and `Expired` enqueue; the batch is
  bounded and oldest-first; the send cap holds; issuing revokes the prior token; `Notification::fake()`
  asserts one mail carrying the raw token; the expiry sweep works.
- `GameAccountReconstructionCompletionTest` — GET renders; expired and invalid render differently;
  POST creates an active verified user, an active link, marks the row `Completed`, and writes the new
  password into the SQLite engine fixture (the `TfsGameDriverAccountIntegrationTest` pattern); replay
  is rejected; a nickname taken between send and completion parks the row without creating a user; a
  driver failure leaves the token usable; the rate limiter fires; **no second verification email**.
- `GameAccountReconstructionAdminTest` — permission gating; resend rotates the token; revoke kills
  active tokens; the audit context actually survives `AdminActivityContextSanitizer`, which is what
  catches the substring trap; no bulk actions are registered.
- `GameAccountReconstructionRegistrationGuardTest` — including with integration disabled.

Unit tests: `GameAccountReconstructionConfigurationTest`, `GameAccountCursorDataTest`,
`GameAccountBatchValidatorTest`, and a table-driven `GameAccountReconstructionClassifierTest` over
the domain policy. Contract: the new reader block, inherited by `ExampleGameDriverContractTest`.

Manual scenarios for [Functional testing](functional-testing.md): import against a disposable
Nekiro 1.5/8.6 database over the SSH sidecar, conflict review, link delivery through Mailpit,
reconstruction, expired link, resend, and revoke.

## Risks

1. **Decision 5 is the structural one.** Engine emails on a legacy server can be a decade stale, and
   recycled addresses are routine. A link grants a full, immediately active, email-verified identity
   plus an engine password overwrite, with no second factor. The configurable TTL, one active token
   per record, and rate limiting reduce the exposure, but the residual risk is structural. The default
   is 72 hours; an installation migrating a server whose addresses are known to be old should lower it
   to 24. State the trade-off plainly in [Security](security.md); accepting it is an operator decision
   made before the first import.
2. **Decision 6 will park a large bucket.** LAAC requires `min:3`, `max:32`, and
   `^[A-Za-z0-9_-]+$`, while TFS 0.4 account names are frequently numeric, two characters, or contain
   spaces and accents. `PublicNicknameNormalizer` also upper-cases the first letter, so normalization
   can *manufacture* a collision with an existing LAAC nickname differing only in that letter's case.
   With no in-panel remedy, part of a legacy server may be unreconstructable without engine-side
   renames.
3. **Decision 1 has no escape hatch and can invalidate a mailed link.** A duplicate group stays
   parked until someone edits the engine database and re-imports, and a newly discovered duplicate
   revokes an outstanding token, leaving a dead link in a real player's mailbox. An "operator picks
   one" action is worth considering for a follow-up milestone.
4. **Decision 3 makes affected accounts invisible.** The operator learns how many engine accounts
   collide with existing LAAC users but never which ones, which will be the first support question.
   Mitigate by logging the external account IDs — never the email — at debug level.
5. **The two-database partial commit is irreducible.** Preflight plus the idempotent engine write
   shrink the window to near zero, but a Phase D failure after a successful engine write leaves the
   player's engine password changed with no LAAC identity. An error-level
   `game_account.reconstruction_partial_commit` entry is the only recovery signal, so it belongs in
   the operator runbook.
6. **Email normalization must agree in three places.** Engine emails are stored verbatim in mixed
   case, the deduplication key is `lower(trim())`, and `users.email` is unique under a
   case-insensitive collation. Write the normalized value into `users.email`, or the unique index and
   the import's duplicate detection will disagree on exactly the rows that matter.
7. **Full-table enumeration reads a live game database.** Use the read-only connection, keyset
   pagination on the primary key, a bounded run size, and hold the import lock for the whole run.
8. **Dead enum cases accumulate.** `GameAccountLinkStatus::Pending` and `Disabled`, and
   `GameAccountOperationStatus::ReconciliationRequired` and `RequiresUserAction`, are already unused.
   This milestone adds a ninth status enum without retiring any of them; a sweep during closeout is
   worthwhile.
