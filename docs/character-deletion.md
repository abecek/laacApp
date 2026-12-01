# Delayed Character Deletion

## Activation and configuration

As part of application setup, apply the complete schema, seed permissions and build the public frontend:

```bash
bin/artisan migrate
bin/artisan db:seed --class=AdminPermissionSeeder
bin/npm run build
```

`config/game-character-deletion.php` controls new requests (`GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_ENABLED`, default true),
`delay_hours` (`GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME`, default 168 hours / 7 days, range 1–8760), `requests_per_minute` (3),
`batch_size` (100) and `schedule` (every minute). Change the environment value and refresh configuration cache;
existing requests retain their recorded deadline.
Set `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME=1h` for a one-hour delay. Restart long-running scheduler processes after refreshing
cached configuration. The deadline is copied into each request; changing the delay never moves
existing deadlines. Disabling new requests does not abandon already-authorized requests: the worker still processes
them. Pause the scheduler/command explicitly during source rollback or maintenance.

Run Laravel Scheduler and a supervised default queue worker (`--timeout=30`) with a shared lock-capable cache.
The scheduled/manual command is:

```bash
bin/artisan game:characters:process-deletions
```

This command performs real, irreversible source deletions for eligible due requests. There is no force/bypass flag.
It bounds work, backs off failures for five minutes, and queues pending notification events independently of source
mutation. No public request waits for SMTP. Queue failures leave the durable outbox available for a later tick.
The command exits nonzero when attempted requests remain blocked/failed verification, while still dispatching other
eligible mail intents. Inspect the per-character attention field rather than blindly rerunning destructive work.

## Owner flow and slots

My Account exposes **Delete** on owned character rows when supported. The dedicated localized page requires the current
LAAC password, explicit irreversible-action confirmation and a fresh, unused authenticator code when the user has
confirmed TOTP enrollment. A recent login/MFA challenge is not reused. Passwords/codes are not journaled and are cleared
from Livewire state after submission. Wrong credentials consume rate-limit attempts; eligibility and strict ownership
are checked again before creating an intent. Source IDs/account IDs cannot be supplied through the public form.

Only active, email-verified users with compatible active source links can request deletion. Credential-read-only links
do not independently prohibit this separately configured lifecycle feature: `credentials_managed` still governs email
and password writes, not character ownership. No user cancellation route/action exists. The page, pending row and first
email direct the owner to open a support ticket instead.

The private dashboard keeps pending characters despite source invisibility, shows the deletion deadline and a
`:count of :maximum characters` counter from the current projection/configured creation limit. Pending and hidden
source rows continue occupying slots; final purge releases them. As with the rest of My Account, the counter describes
locally synchronized data, while TFS enforces the authoritative creation limit. Sync never overwrites the LAAC-owned
`deletion_pending` field. Public queries and other LAAC character mutations must respect `CharacterDeletionGuard`.

## Deletion behavior and safety guards

Only the profile for TFS 1.5 downgrade by Nekiro (8.60) implements `characters.delete`. Core uses
`GameCharacterDeletionInterface`; the package composes `TfsCharacterDeletionInterface` in its profile factory.
Other profiles must supply their own verified adapter rather than inherit SQL assumptions about table names or
deletion semantics.

The source schema includes `players.deletion` (BIGINT). Login-list, game authentication and player preload require
`deletion = 0`. LAAC writes a unique positive per-request marker, never changes unrelated deletion flags, and verifies
the same account/player identity and optional creation stamp before every transition. It does not modify TFS schema.

Requests and purges reject online characters (authoritative `players_online`), protected groups, configured starter
samples, the configured technical ban moderator, guild leaders, house owners, penalty issuers and active account bans.
Guards are repeated at purge, not trusted from an old projection. A dependency added during the delay postpones purge.
LAAC also checks for an active house listing or unresolved house auction funds before accepting deletion.
In house `read_write` mode it checks published house ownership. See [Houses](houses.md).

Required guard tables are `players_online`, `guilds.ownerid`, `houses.owner`, `account_bans`, `account_ban_history`,
`ip_bans` and `player_namelocks.namelocked_by`. Missing tables, privileges or incompatible schemas fail closed.

> [!IMPORTANT]
> In the verified TFS schema, deleting a penalty issuer can cascade-delete active bans and their history, and deleting
> a guild owner can cascade-delete the guild. Those dependencies block deletion. Do not bypass these checks manually.

A guild leader must [transfer leadership or dissolve the guild](guild-leadership-and-deletion.md) before requesting
character deletion. The source guard applies at both initial scheduling and final purge; shared guild-command
reservations also prevent overlapping portal operations on the same character.
> The source must use verified InnoDB transactions, foreign keys and cleanup triggers. The runtime login needs SELECT
> on source identity/guard tables plus narrowly scoped UPDATE/DELETE on `players`; existing SELECT/INSERT creation
> grants alone are not sufficient. Review custom tables and their FK/cleanup behavior before enabling deletion.

The source transaction locks the account, player and dependency reads, then compares the exact marker. The app
coordinates request processing, cancellation and character sync with the shared Characters lock. External tools/engine
code that ignore this protocol cannot be fully serialized by LAAC. Marking deletion prevents new ordinary logins but
does not kick an already logged-in character, and checking online state cannot eliminate all in-flight login races.

TODO(TFS): provide a supported engine-side lifecycle/kick gate for atomic exclusion of online/in-flight character
sessions and privileged administrative mutations. Do not pretend a database flag provides that guarantee today.

## Support/admin cancellation

**Public Users → View → Game Characters** shows deletion state, UTC deadline, sanitized attention details and a pending
filter. The same columns/actions are available on the standalone **Users → Game Characters** page at
`/admin/game-characters`, including characters without a linked public user. Both lists use the same table definition.
The standalone list requires `public.users.view`; cancellation still requires the additional permission below.
`public.users.view` plus `game.characters.deletion.cancel` permits **Cancel deletion** before a permanent purge
intent begins. No owner, ordinary admin or visibility permission alone can authorize cancellation.

Cancellation is an intent first. LAAC clears only its own marker in TFS and publishes `cancelled` only after source
confirmation. The request retains `cancelled_by` and `cancelled_at` for audit. An account-scoped read is attempted to
refresh the projection; read failures do not undo source restoration, and normal synchronization can repair stale
display data. Visibility preferences are never forcibly made public. The user/account ban status is not changed.

Once `purging` is durably recorded, cancellation is disabled: a lost source acknowledgement may already mean permanent
deletion. Only `CharacterDeletionBlockedException`, issued after verifying the same existing row and our marker, returns a purge
to `pending` so support may cancel. Changed ownership, fingerprints or markers are not proof of a reversible purge.
Cancelled requests never produce a completed-deletion email; an undelivered scheduled email is discarded.

## Journal, recovery and mail

`game_character_deletions` retains immutable source scope, owner, original contact snapshot, fingerprint, unique marker
and deadline with mutable workflow state. Attempts are counted durably before source calls. A later guard failure after
an unknown mark never releases the freeze as if no earlier write happened. One active request per local character
prevents duplicate submissions. Credentials are never retained.

Verified portal identity changes mirrored to the same source account do not abandon an authorized deletion. The worker
checks current verified contact data against TFS while retaining the original snapshot for audit. Divergent identities
or changed source links still pause writes for operator verification. Each notification captures its recipient when
its transition is confirmed; previously queued notices for an old address are discarded, not redirected blindly.

| State/outcome | Behavior |
| --- | --- |
| `marking` | Durable intent exists; login blocking is not claimed until TFS confirms the marker. Unknown writes are retried through a locked read. |
| `pending` | Marker confirmed, first mail recorded, character frozen and waiting for its copied deadline. |
| `cancelling` | Admin cancellation awaits source confirmation; no local-only unlock. |
| `purging` | Durable noncancellable intent precedes physical deletion. The same marker/identity must still match. |
| `completed` | Source absence confirmed; local character/skills and online membership removed, completion mail recorded. |
| `cancelled` | Own marker cleared, local freeze released; audit retained. |
| `failed` | Known first-attempt guard rejection; no source change, freeze released and no success mail. Later rejected retries of uncertain marks remain frozen. |
| Outage/unknown commit | Keep intent/freeze, store a sanitized error, back off and verify on a later tick. Never claim source rollback or success from an exception alone. |
| Changed source ownership/link, fingerprint, marker or divergent contact identity | No destructive write across the changed boundary; operator verification is required. |

Notifications use `game_character_deletion_notifications`, unique per request/event, and a separate queued job.
There are three events: **scheduled** (name, exact UTC deadline, support-only cancellation), **completed** after confirmed
physical removal, and **cancelled** after TFS confirms clearing the deletion marker at an admin's request. Failed or
uncertain cancellation attempts do not generate a success notice; a confirmed retry records the event only once.
Cancellation does not lift independent bans or other login restrictions. Workers lock/recheck the current recipient
and source link; changed addresses, transferred links,
deleted owners and cancelled undelivered scheduling notices are discarded rather than disclosed incorrectly.
SMTP errors leave `sent_at` unset. SMTP acceptance followed by a crash before local commit can still produce a duplicate
on retry; the outbox prevents normal redispatch duplication, not impossible cross-system exactly-once delivery.

Completed requests remain as minimal audit/tombstones; the full character projection is removed. A rollback/reimport
of the same external ID cannot automatically resurrect its public profile or owner listing. Historical death/operation
records may retain names for history. Pause workers before restoring TFS, inspect affected request markers/identities
and reconcile deliberately; do not bulk-clear source flags, delete journals or reset them to replay writes.

## Functional checks

The pending character's **Contact support** link opens the authenticated ticket creation form with an editable English
subject and message containing the character name, LAAC public-user ID, local and game character IDs, request ID,
and scheduled UTC deadline. The external identifier uses the engine-neutral label **Game character ID**. The
`template=character-deletion` selects the registered support template and `context` contains only the local ID;
the server loads the owner's ongoing request.
Foreign, invalid or completed request references leave the standard form blank. Opening the form creates no ticket
and never cancels deletion automatically; the user must submit it and support must process the request.

Use disposable characters, source snapshots and test mail. Verify password/TOTP replay/rate limits, foreign IDs,
unverified/banned users, online/house/guild/sample/moderator/penalty guards, the configured delay, slot retention,
source login exclusion, pending visibility after bulk sync, admin-only cancellation and deadline/purge races.
Exercise source outages and lost mark/purge acknowledgements: no premature success mail, local-only restoration or
duplicate writes. Confirm all three mail types, suppression after recipient changes, FK cleanup and tombstone handling
after rollback. Integration tests use an isolated SQLite source; verify actual MariaDB grants/FKs/locks and TFS login
behavior on the target engine before production activation.
