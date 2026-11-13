# Game Account Bans

## Ownership and scope

TFS owns game bans. LAAC maintains an independent, local snapshot of active `account_bans` and a durable journal
of administrator requests. Neither public requests nor the admin grid query TFS. The independent ban sync does not
run as part of Players Online or character synchronization.

The verified profile is `tfs` / `nekiro-1.5-8.6`. It implements `GameBanSourceInterface` and advertises
`accounts.bans.manage`. Other profiles must implement and declare that contract explicitly. Account bans apply to
every character on the account. IP bans, character name locks, ban extensions, and public lists of
ban reasons are outside this integration.

## Setup

Run the application migration and refresh admin permissions after deploying:

```bash
bin/artisan migrate
bin/artisan db:seed --class=AdminPermissionSeeder
```

Configuration lives in `config/game-account-bans.php`:

```dotenv
GAME_ACCOUNT_BANS_SYNC_ENABLED=true
GAME_ACCOUNT_BANS_SYNC_SCHEDULE="*/5 * * * *"
GAME_ACCOUNT_BANS_MAXIMUM_ROWS=10000
GAME_ACCOUNT_BANS_HISTORY_MAXIMUM_ROWS=10000
GAME_ACCOUNT_BANS_STALE_AFTER_SECONDS=900
GAME_ACCOUNT_BANS_PUBLIC_BADGE=true
GAME_ACCOUNT_BANS_WRITES_ENABLED=true
GAME_ACCOUNT_BANS_WRITE_MODE=bridge
GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID=
```

Synchronization, public ban badges, and the write flag are enabled by default. Runtime writes remain unavailable
until `GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID` is filled in with a valid technical moderator character ID.
An empty value does not disable synchronization. A working scheduler is required to verify uncertain outcomes
and release expired managed portal blocks. The configured row limit is clamped to
1–100,000, and the public snapshot freshness interval has a minimum of 60 seconds. A snapshot exceeding the row
limit fails as a whole; LAAC never truncates it and mistakes omitted bans for lifted bans.

For write access, set the moderator ID to a persistent, existing **TFS character ID**, not a LAAC admin ID, TFS account
ID, nickname, or email. Nekiro requires `banned_by` to reference `players.id`; LAAC accepts moderator characters in
groups 4, 5, or 6. The actual acting LAAC admin ID and change reason are separately recorded in the operation journal.
Do not delete that technical TFS character: Nekiro's `ON DELETE CASCADE` foreign key would delete its active bans and
their engine history. Protect the technical character operationally.

The read connection needs `SELECT` on `account_bans`, `account_ban_history`, `accounts`, and `players`.
The runtime connection selected by the existing
game-account runtime configuration needs `SELECT` on `accounts`, `players`, and `account_bans`; `INSERT`, `UPDATE`,
and `DELETE` on `account_bans`; and `INSERT` on `account_ban_history`. Use transactional InnoDB tables. No schema
modifications or broad administrative grants are needed **in direct mode**. Bridge mode instead needs the optional
[source account runtime installer](../integrations/tfs/README.md#existing-installation-enable-account-bans-and-administrative-kick)
and normal command-publishing grants; PHP does not execute the procedure or write ban tables in that mode.
Read and runtime connections must address the same
authoritative TFS database, not a lagging replica. Incorrect grants fail safely; an uncertain commit needs verification.

`credentials_managed` controls password/email synchronization, not moderation. A verified active read-only credential
link permits ban management only when ban writes are enabled, the moderator ID is configured, and the dedicated
ban permission checks pass.

## Synchronization and storage

```bash
bin/artisan game:sync:account-bans --dry-run
bin/artisan game:sync:account-bans
```

The command can be run manually with scheduling disabled. With scheduling enabled it runs every five minutes by
default through Laravel Scheduler. It shares a per-server `account_bans` cache lock with admin writes. Deployments
must use a shared cache and keep `GAME_SYNC_LOCK_SECONDS` longer than the maximum operation duration, with bounded
database/network timeouts. Scheduler overlap protection is supplementary, not the correctness boundary.

A successful read atomically replaces the active snapshot and advances the ordinary sync run/checkpoint. It then
verifies pending operations and managed portal blocks. Up to 100 pending operations are checked per run, oldest
first. Failed reads preserve the previous snapshot and never release portal bans. A successful empty read publishes
an empty list; restoration still requires a separate successful account-identity check.

`--dry-run` reads and validates only: no snapshot, run, checkpoint, journal, status changes, or pending-operation
recovery are written. It acquires the same lock, so it can briefly make another ban operation report busy.

The app database contains:

- `game_account_bans`: active engine observations, scoped by server, driver, profile, and external account ID;
- `game_account_ban_controls`: ownership tokens for portal blocks imposed locally or mirrored from TFS, including
  origin (`laac`/`external`), prior status, link/identity/session tokens, expected source fingerprint, and private
  reason, issuer label, start/expiry, and last-verification time;
- `game_account_ban_operations`: immutable request identity, acting admin, reason, action, expected fingerprints,
  expiries, and mutable processing state. It intentionally survives user deletion for audit purposes;
- existing `game_sync_runs` and `game_sync_checkpoints` for the independent `account_bans` dataset.

No credentials, SQL, connection details, or source IP addresses are stored in the ban journal. Ban reasons are
private moderation data, available only to authorized admins and the affected authenticated owner, and must be
covered by the deployment's restricted access and retention policy.

## Bans imposed outside LAAC

Both confirmed LAAC bans and first observations of linked external bans create private email notifications.
See [Email notifications](#email-notifications) for deduplication, delivery, and expiry behavior.

A successful sync mirrors an active TFS ban into portal `Banned` when a compatible active local link exists and
the current engine nickname/email verifies that link. This includes linked privileged game accounts: staff-target
protection applies to issuing writes, not to respecting an already-existing authoritative ban. Unlinked accounts,
changed identities, deleted portal users, and unverified pending operations are not guessed or silently adopted.

The mirror saves the exact pre-ban portal status and invalidates old portal sessions once. Repeated observations
refresh private details without repeatedly invalidating a newly authenticated restricted session. If the source
ban changes outside LAAC, its new details are mirrored and ownership becomes `external`; the original pre-ban
portal status is preserved. External bans remain read-only in admin: respecting a ban does not authorize changing
an engine operator's decision.

After a successful source check confirms expiry/removal, the same guarded restoration rules apply to either origin.
A previous `Suspended` is restored as `Suspended`, and an independent previous `Banned` stays `Banned` rather than
becoming `Active`. A legacy portal ban without a matching source ban is untouched. A matching source ban can provide
its private details without claiming ownership of that older independent portal restriction.

Detection is eventually consistent: external changes take effect on the next successful `game:sync:account-bans`
(every five minutes by default when scheduling is enabled). The sync never issues or replays game-ban writes.
This describes portal mirroring; optional TFS-side live enforcement runs independently at the bridge tick frequency.

## Owner-facing ban information

`/account` and localized equivalents show a dedicated, mobile-friendly restricted view for a verified linked
banned account. The owner sees the original reason, who imposed the ban, start time, expiry/permanent marker, and
last-verification time, all in UTC. LAAC-origin bans retain the acting administrator's nickname at issue time;
external bans use the TFS moderator character name. Emails, credential data, and raw technical IDs are not exposed.
Missing names/details show an unavailable state rather than a guessed issuer.

The owner must provide the correct password and complete existing configured TOTP/recovery-code verification.
This creates a **restricted** session, not normal account access. The positive route allowlist permits only the
ban view, POST logout, and language switching. Other requests, including signed old Livewire account-form updates,
redirect to the ban view without running the action. Existing sessions invalidated by the ban must log in again.
An unrelated legacy portal ban or a mismatching/deleted link does not gain this restricted login automatically.

New agreement acceptance and mandatory **new** 2FA enrollment do not block reading the reason: they would require
account-management access. Existing enrolled 2FA is not bypassed. Missing email verification is still required before
password login can complete. The ordinary active-account gates resume after a verified release to `Active`.

During source failure, stale or expired last-confirmed details remain visible with a verification warning; the page
does not independently release a ban by its expiry timestamp. This view is independent of the optional public
character badge flag. Private reasons/issuer data are never passed to public character DTOs or ranking/search pages.

## Admin workflow

The public-user detail view includes a **Game Bans** relation group, available only with both `public.users.view`
and `game.bans.view` permissions:

- **Current Game Ban** shows the last confirmed tracked ban, including external bans, with start/expiry in UTC,
  original reason, issuer label, source, and last verification. An expired observation is not proof of release.
- **Ban History** combines completed LAAC impositions and imported TFS archives in the configured source scope.
  It shows source, reason, issuer, recorded time, available source start, original planned expiry (LAAC), and actual
  end (TFS). TFS `expired_at` is an actual end/removal time, never presented as an original scheduled expiry.
  Exact matched LAAC/TFS records appear once. Failed, pending, review, shorten, and lift attempts are not new bans.
  Confirmed LAAC operations retain the exact source start timestamp even before a TFS archive exists and after
  lifting. Older records use matched source history when available; request creation time is never substituted.

Both sections are read-only and appear only on the view page. Shortening/lifting changes and uncertain attempts
remain in the operation journal. Historical observations are imported into `game_account_ban_history`, not fabricated
as LAAC operations, and do not send mail, change status, or invalidate sessions.

The existing `game:sync:account-bans` command (including its scheduler and `--dry-run`) reads active bans and bounded
history before publication. `GAME_ACCOUNT_BANS_HISTORY_MAXIMUM_ROWS` independently limits history to 10,000 rows by
default (1–100,000). Missing grants/tables, malformed history, or overflow fail the sync without partial publication;
monitor failures and raise the bound deliberately before the historical table outgrows it. Dry runs write nothing.
Apply the app history migration before deployment. No TFS schema changes or writes are made by history import.

Imported observations are append-only and deduplicated by scope, account, start, reason, and engine issuer ID, not by
source row ID or mutable moderator name. Reused source IDs after rollback cannot overwrite different archived bans.
Identical duplicate source rows collapse; for a corrected ending time the first imported observation is retained.
Entries survive source deletion, cascade cleanup, and rollback. This is not an authoritative reconstruction of changes
that were never observed. Identical bans at the same start timestamp cannot be distinguished without an engine event ID.

Ownership uses an active compatible link and current verified TFS nickname/email; unlinked observations remain local
but are not shown under an arbitrary user. Later syncs may associate them after linking. Once associated, a record
is never transferred to a different user. TFS history contains no old account nickname/email, so historical ownership
before a first import cannot be proven if an account ID was already reused; operators must validate migration data.
Correlation with a LAAC imposition requires a unique exact original source fingerprint reconstructed with the original
planned expiry, even after shortening. Ambiguous/nonmatching observations remain explicitly separate, rather than
silently merging unrelated bans. Source deletion never deletes the independent LAAC audit.

**Users → Game Bans** shows the local snapshot, engine account ID, associated LAAC user if any, private reason,
issuer, expiry, and last source-check time. **Banned by** uses the captured LAAC administrator nickname only when
the locally owned ban matches the exact source fingerprint; otherwise it uses the observed TFS moderator name.
Missing issuer data displays **Unavailable**. The associated user links to their moderation view.
The issuer label consistently links to the original LAAC administrator's detail view in this grid, Current Game Ban,
and Ban History, provided that administrator exists and the viewer has `admin.users.view` permission.
Deleting/renaming the admin does not replace the captured label with a different identity; external TFS names never
become LAAC admin links merely because their nicknames match.
All dates in the ban grids, journal, and user ban relation tables use `YYYY-MM-DD HH:mm:ss` in UTC,
with the timezone stated in column labels. Permanent bans retain the **Permanent** label instead of a date.

The journal is available through **Users → Game Ban Operations** or the **Ban operation journal** button on the bans grid.
These tables are read-only, paginated, and cannot create, edit, or delete rows
through CRUD. The grid can contain an expired observation until the next successful sync; inspect its expiry and
last-check time rather than treating an old snapshot as current.
The journal's LAAC user/admin IDs link to their authorized detail views while those records exist. Its TFS account
ID links to the public user only while the original scoped account association remains active and unchanged;
missing records, changed links, or insufficient permissions leave the identifier as plain text.
Journal filters support exact TFS account ID, LAAC user ID, admin ID, action, and processing state. Filters combine
with AND and retain the configured source scope; they do not load all users/admins into dropdowns.

Apply the application migration `2026_11_07_000004_link_game_ban_controls_to_impositions` before using issuer links.
New bans store their original imposition operation ID in the local ownership token; shortening preserves it and
external replacement clears it. Existing LAAC ownership tokens are backfilled only through a unique completed
fingerprint chain within the same source, user, link, and identity. Missing, ambiguous, or cyclic chains remain
unlinked rather than attributing a ban to the latest moderator. This migration reads/writes LAAC only, not TFS.

Permissions are separate:

- `game.bans.view`: inspect the grid and journal;
- `game.bans.impose`: impose a new ban on a verified linked account;
- `game.bans.manage`: shorten or lift an unchanged LAAC-managed ban.

These do not grant access to public-user details; that requires the existing public-user permission. Super admins
retain the existing permission bypass but cannot bypass domain validation, source protection, or configuration.

The public-user view offers red **Ban User** before **Edit**, with the same actions on the edit page. The form
requires a nonempty reason of at most 255 characters and either a future UTC expiry or **Permanent**. The action
offers **3 days**, **7 days**, **14 days**, and **30 days** buttons next to the expiry field. They fill an editable
UTC date relative to the current time, at minute precision; clicking a preset does not submit or impose the ban.
The expiry field and presets are hidden while **Permanent** is selected. The action
first commits a technical intent, revalidates the source identity under a TFS transaction, writes the game ban,
and only after confirmation sets the portal status to `Banned` and increments its authentication session generation.
Existing portal sessions fail subsequent authenticated access; the admin identity itself is not changed.

**Manage Ban → Shorten Ban / Lift Ban** requires a change reason. Shortening preserves the original TFS reason,
moderator, and start time; the journal records the new moderator's explanation. A permanent ban can become timed.
A timed ban can only be shortened to a future date, not extended. Lifting archives the original game ban to
`account_ban_history` with the actual lift time and deletes the active game row in one engine transaction.

The ordinary status select cannot set `Banned` or change a banned/pending user's status. Backend validation applies
even to crafted Livewire requests. Use the dedicated actions; never change raw portal status to bypass recovery.
Email activation also rechecks the current user and pending intent under the user lock: an old verification link
cannot turn a banned account back into `Active`. Unverified banned users can request a fresh activation email
using the ordinary neutral resend form. A valid token confirms their mailbox and is consumed normally, but keeps
the ban, ownership control, session version, and TFS state unchanged. Password/MFA login then grants only the
restricted ban-information view, and only when the verified game-account ownership checks pass.
Credential activation is not attempted for a banned account. Suspended/deleted users remain ineligible.
An unresolved pending game-ban intent still rejects verification and leaves the token unused.

When a verified source check or a confirmed lift releases a managed block, the prior portal restriction is restored.
The sole activation exception is a prior `PendingEmailVerification` state whose mailbox was confirmed during the ban:
it becomes `Active` only when that ban is released. Unconfirmed accounts remain pending; prior suspension or an
independent ban is not cleared by mailbox confirmation.

## Email notifications

Confirmed impositions create one email for the affected linked LAAC user. This also applies to a ban originally
issued in TFS, including an existing active ban first synchronized after deployment. Unlinked or identity-mismatched
accounts are not guessed by email. A first successful sync also records notices for previously mirrored controls;
historical bans that have already ended are not backfilled. Unverified email addresses may receive the notice, just
as they may receive activation links; the mail does not verify the address or grant account access.

Confirmed explicit LAAC lifts and externally observed early removals create a removal notice. Source removal before
the recorded deadline can also result from rollback; the mail does not invent a lifting administrator or promise
unrestricted account access. A permanent ban has no expiry, so verified removal is treated as a lift. Ordinary timed
expiry creates **no email** and there are **no advance-expiry reminders**. When a source row disappears after its
recorded expiry, LAAC cannot distinguish expiry from an unobserved manual lift and deliberately sends no removal mail.
Each confirmed shortening sends a separate notice with the previous and new UTC deadline; a previous zero expiry
is shown as **Permanent**. This includes an earlier deadline observed in TFS for the same ban start timestamp.
The original TFS issuer is not guessed to be the person who shortened the ban. A first import has no previous
deadline and sends only the imposition notice; skipped intermediate source changes are not reconstructed.
Extensions do not create shortening notices, and expiry still produces no mail. A confirmed explicit LAAC lift
remains a lift even if recovery confirms the operation after the former expiry time.

The app transaction records a durable intent in `game_ban_notification_outbox` alongside the portal transition.
No SMTP or queue dispatch runs inside the ban-management transaction. A mail/Redis outage cannot undo a ban or cause
the TFS write to repeat. Notification intent insertion failure rolls back local publication and uses the existing
pending-operation recovery flow rather than losing the mail silently.

Laravel Scheduler runs `game:bans:dispatch-notifications` every minute, independently of the ban-sync enable flag.
It queues up to 100 pending rows per invocation on the configured default queue. Run a normal queue worker:

```bash
bin/artisan migrate
bin/artisan queue:work --timeout=30
# Optional manual dispatch; it only queues delivery and never reads or writes TFS:
bin/artisan game:bans:dispatch-notifications
```

Keep the worker supervised and Scheduler running. Use a durable asynchronous backend such as the default Redis queue,
a shared cache for unique-job locks, and `retry_after` longer than the 30-second job timeout. SMTP timeouts should be
bounded below that timeout. Each job retries up to five times with 60/300/900/1800-second delays; pending outbox rows
remain available for subsequent dispatch after a failure or lost queue job (unique locks expire after one hour).
The `sync` queue driver delivers during the dispatcher command, not during the ban action. Configure real SMTP rather
than a logging transport when private ban mail must reach users; Mailpit captures it locally.

A unique message key includes the source scope, engine account ID, source ban start timestamp, verified owner identity,
and event kind. Imposition keys exclude mutable reason/expiry fields, so repeating syncs, retries, and shortening
do not create another imposition notice. Shortening keys additionally include the previous/new deadline pair, so
each distinct observed reduction notifies once, and replaying the same transition does not send it again. A source
extension followed by the identical reduction pair is deduplicated because TFS exposes no revision/event ID.
A later ban with a different source start time is a new event. Nekiro has no immutable ban
ID: an identical-account ban replaced with the same start timestamp cannot be reliably distinguished and is deduplicated.
Pending notices use the latest confirmed details; delivered snapshots are not overwritten. Retain terminal outbox rows
as deduplication tombstones: deleting them can allow a still-active ban to be notified again.

Jobs contain only the outbox ID. Before delivery, LAAC rechecks the recipient email, active source-compatible link,
and identity fingerprint. Missing/deleted recipients, changed addresses/owners, and obsolete or already-expired
imposition/shortening notices are permanently marked `discarded_at`, never redirected to another address. Mail includes the
private reason, available issuer, UTC dates, and an absolute My Account link; it exposes no credentials or tokens.
Restrict access and retention for outbox data just as for the ban journal.

The row lock and `sent_at` prevent repeated completed deliveries, including after another sync or duplicate job.
SMTP itself is not transactional: a worker dying after SMTP acceptance but before committing `sent_at`, or an ambiguous
SMTP timeout, can still cause a retry duplicate. Exactly-once delivery would require a mail provider with an idempotent
send API; LAAC does not claim that guarantee. Normal sync reruns do not produce duplicate mail.

## Failure and edge-case behavior

Source-row-only recovery in this table applies to the direct writer. Bridge-backed requests additionally require
their exact durable command receipt; a matching unrelated source row is never proof that the command committed.
The regular bridge reconciler collects that proof. Runtime outcomes after a known commit are described separately below.

| Situation | LAAC behavior |
| --- | --- |
| TFS explicitly rejects validation | No game/business changes; portal status and session generation remain unchanged. The journal records `failed` when intent was already prepared. |
| SQL/network failure before or during commit | The result is not assumed to be a rollback. Intent stays `pending`; the UI reports that verification is required. No automatic write retry occurs. |
| TFS commits, but the local transaction fails | The TFS ban can already apply. Portal publication rolls back; intent stays `pending`. Cron verifies the exact source identity and resulting row, then finishes locally without repeating the game write. |
| A known rejection cannot be journaled locally | Intent may remain pending. A later differing source result becomes `review`, never an automatic retry. |
| Pending result exactly matches the expected source state | Cron finalizes the portal transaction once. Repeated finalization cannot increment the session generation twice. |
| Pending result differs, including a lost row after rollback | Journal becomes `review`; LAAC does not guess, overwrite TFS, or replay the ban. |
| A ban expires before a pending impose is verified | If its exact expired row still exists, the operation completes without creating a new portal block. If TFS already removed it, the result requires review. |
| Another admin submits a stale modal | Expected fingerprints differ; the request is rejected. Reopen the form before deciding again. |
| Another ban operation or sync holds the lock | Return a busy message; no write is attempted. |
| Identity, local link, portal status, or session generation changes during an uncertain operation | No newer local decision is overwritten. Finalization requires review. |
| Portal user is deleted or its game link is removed | The engine ban is not silently lifted. Automatic portal restoration no longer has a verified owner; the journal remains available for operator review. |
| Managed ban expires normally | After a successful TFS check, restore the prior portal restriction and remove the ownership token. A prior pending-activation state becomes `Active` only if email was confirmed meanwhile. Old portal sessions stay invalid. |
| Ban is removed directly from TFS, or a TFS rollback removes it | A managed portal block is released only if identity, link, status, and session generation still match. TFS remains authoritative; LAAC does not recreate the missing ban. |
| Rollback reuses an account ID for another nickname/email, or the account disappears | Identity verification fails. LAAC does not ban or unblock the unrelated account. Operator investigation is required. A complete reuse of the same ID, nickname, and email cannot be detected without a stronger engine identifier. |
| Source row changes outside LAAC | After identity verification, mirror the new details and mark ownership `external`, keeping the exact original pre-ban portal status. It is read-only in admin. |
| A ban originates outside LAAC | A verified active link is mirrored to portal `Banned`; old sessions are invalidated and the owner can log in only to inspect the private reason. Unlinked or mismatching accounts are skipped. |
| A legacy portal account is already `Banned`, without an ownership token | It stays banned. A matching external ban can supply details, but restoration preserves the older `Banned` instead of guessing `Active`. |
| An expired TFS row still occupies its primary key | No replacement or lift is attempted. Nekiro can queue asynchronous cleanup by account ID; replacing the row could let that cleanup delete a newer ban. Wait for engine cleanup and confirm completion. |
| Target has account type 4+ or a character outside groups 1/2/3 | Write rejected: protected game staff can bypass normal ban checks. Tutors and senior tutors (2/3) remain ordinary players for this workflow. If a managed target is later promoted to staff, resolve it with an engine operator. |
| Moderator character is missing or not group 4/5/6 | New ban rejected without changing portal state. |
| Snapshot is stale, over limit, or source is unavailable | Preserve the last published snapshot; do not release portal blocks from a failed read. A stale public badge is hidden, not interpreted as proof of no ban. |
| Snapshot publication succeeds but recovery then fails | The sync command reports failure although the snapshot run/checkpoint can already be completed. Pending ownership/status recovery remains for a later run; inspect both journals. |
| Scheduler is stopped | No expiry restoration or uncertain-result verification happens automatically. Run the command manually and repair the scheduler. |

There is no atomic transaction spanning both databases. The technical intent is an intentional durable write even
when the game rejects the operation; it is not a successful business change. LAAC never claims an unknown commit
was rejected, and never performs compensating/unban writes blindly.

For `review`, inspect the journal, both account identities, current TFS ban/history, local link, portal status,
and ownership token. Restore the desired authoritative source state only through an approved operator procedure;
do not simply mark the operation completed or enable login. There is deliberately no generic “retry” or “approve”
button that could turn uncertainty into an accidental ban or unban. Stale ownership and legacy portal bans require
explicit, audited operator repair; the normal UI cannot override them.

## Public presentation and limitations

With `GAME_ACCOUNT_BANS_PUBLIC_BADGE=true`, eligible public character profiles display the existing ban badge only
for fresh, compatible, active local observations. Reasons and moderator details are never passed to the public DTO.
The flag defaults on. Public visibility and eligibility for search/rankings do not change because of a ban.
Online membership reflects actual sessions after the independent online sync; the ban handler never fabricates it.

An SQL-only ban blocks the account's **next TFS login**. Direct mode alone does not disconnect an already-online
character. The optional bridge path below enforces it in the running engine. Permanent expiry is `0`;
timed bans are active through the exact expiry second,
matching Nekiro's `time > expires_at` expiration condition. All timestamps and admin date inputs use UTC. Keep LAAC
and TFS clocks synchronized; a wrong clock changes expiry and freshness decisions.

## Runtime enforcement and administrative kick

`GAME_ACCOUNT_BANS_WRITE_MODE=bridge` is the default source-owned ban writer. Explicit `direct` retains the legacy
synchronous SQL-only behavior. Unknown values fail closed; an unavailable bridge never falls back to direct SQL.
All three existing admin actions and their permissions/ownership checks use the selected writer. Only the engine
executes impose/shorten/lift source writes in bridge mode. Operator installation, source grants, Lua settings and
activation commands are in the [bridge README](../integrations/tfs/README.md#existing-installation-enable-account-bans-and-administrative-kick).
The transport is the existing command bus, not a new public game HTTP endpoint; no TFS core changes are required.

The transaction in `laac_bridge_account_action_v1` checks scope, immutable hash, TTL, linked account identity,
protected account/character groups, exact expected ban fields and moderator. It commits the source change together
with a command-linked execution row. Shortening preserves original details; lifting archives and deletes atomically.
Replaying that command does not rewrite a ban, even if its original TTL has elapsed or the ban was subsequently lifted.

For imposition, the receipt first reports `ban_committed=1`, `enforcement=pending`, with transport state `queued`.
The LAAC progress consumer can finalize portal restrictions and the notification outbox at that point, while the
runtime effect still awaits completion. This also allows a subsequent shorten/lift without waiting for a failed kick.
The final source result records enforcement separately. See **Game Ban Operations → Game enforcement / Bridge command**
and **Game Bridge Operations → Result**; ban state `completed` does not by itself prove every session was kicked.

The Lua handler captures all current sessions of the account, including multiple characters/clones, with GUID,
runtime ID, login timestamp and engine-instance identity. For each matching current session it rechecks the exact
active source ban, obtains the character's own town temple, teleports, checks `player:save()`, then forces removal.
It does not change town, vocation, inventory, experience or perform a death. It never reuses removed player userdata.
An offline account is a harmless `already_offline` result. Shorten/lift do not teleport or disconnect players.

With the guild runtime extension installed, ban enforcement also captures independent guild memory refresh retries.
See [post-ban read-side recovery](guild-activity-notifications.md#refresh-after-ban-enforcement); refresh failures
do not reapply the ban or disconnect other guild members.

| Runtime outcome | Behavior |
| --- | --- |
| Temple lookup/teleport or checked save fails | Keep the committed ban, still attempt kick, log bounded error codes and report `completed_with_warning`. A successful removal is not proof that custom logout hooks saved the temple position. |
| Removal cannot be confirmed | Keep the command queued; retry only captured sessions. The portal ban remains effective. |
| Exact ban is gone, expired or replaced before enforcement | Report `superseded`; do not kick on that obsolete command. A fresh source read decides portal state; mismatches require review rather than replaying a source write. |
| Source recheck or snapshot read is unavailable | Retain queued work. An SQL read failure is not proof of unban or an offline account. |
| Source commit is known but local publication fails | Retain its receipt; retry local publication without repeating source mutation. |
| Session disappeared or a new login replaced it | Skip the new session and report `session_changed`. Never blindly kick a later login on an old command. |
| Engine/script instance changed after capture | Report `runtime_interrupted`, retain evidence for operator review, and do not replay the old session effects. |
| Envelope expires before source preparation | Reject without mutation. Expiry after a known ban commit does not undo that ban. |

Source SQL and engine effects are not a single atomic transaction. An unrelated engine/operator write can still race
the tiny interval between the last source recheck and forced removal; this PoC does not claim a distributed lock
against native `/unban`. Custom logout hooks may change position/state after the checked save and must be tested
on the actual server. Keep clocks synchronized and follow the bridge restore/drain procedure after database rollback.

### External active bans

The optional TFS setting `enforce_external_bans` defaults to **false** in `bridge-settings.lua`, not LAAC `.env`.
It catches online sessions left connected after a ban inserted by SQL/another writer that did not kick them.
Enabling it performs bounded live-session checks after each bridge tick, using the same temple/save/disconnect
helper. Per-character SQL runs synchronously in Lua and can load the TFS DB or stall the engine.
`external_ban_batch` defaults to 10 and is clamped 1–100.
At a two-second tick,
stable populations are normally revisited within approximately `ceil(online sessions / batch) * 2` seconds;
this is not a latency guarantee under churn or a source outage. It also covers active bans on engine reconnect paths.
The source ban must still be active; source account types/groups 4+ are protected. It never creates or rewrites bans.
It operates independently of LAAC's five-minute snapshot schedule. That sync remains responsible for mirroring
external bans, expiry, local projections and emails. Set the Lua option to false to disable this source-side check.

### Manual administrative kick

`GAME_CHARACTER_KICK_ENABLED=true` (default) exposes **Kick from game** under Actions on both the global
**Users → Game Characters** grid and **Public Users → View → Game Characters**. It requires both `public.users.view`
and `game.characters.kick`,
a confirmation and a 1–255-character reason.
It affects only the selected character's current captured sessions, without teleport, ban, portal status change or
email. TFS verifies source owner/name/group again; super-admin is not a staff-target override. Global moderation
can also target an imported character without a LAAC account link: LAAC reads the current source account identity
through the profile contract, verifies the locked local target and records a nullable public-user association.
The per-user action still rejects characters that no longer belong to that user.

The shipped Lua settings `allow_ban_management` and `allow_character_kick` are true; `enforce_external_bans` is false.
The master LAAC transport switch `GAME_BRIDGE_ENABLED` still defaults to false and must be enabled after source
installation. Feature defaults do not bypass compatibility, heartbeat or permission checks. Updating templates does
not overwrite an installation's existing `.env` or deployed Lua settings.

`GAME_CHARACTER_KICK_TTL_SECONDS=30` is clamped 10–60; `GAME_CHARACTER_KICK_REQUESTS_PER_MINUTE=10` is clamped 1–60
per admin. Duplicate pending kicks for the same local character are rejected. Neither grid displays technical
kick-status/result/command columns. After an explicit request, a shared feedback component polls its source
acknowledgement every two seconds while the listing stays open and shows a notification when it completes.
TFS `already_offline` produces a clear **character is offline; no kick was needed** notification. A stale LAAC online
snapshot never suppresses the action or substitutes for source confirmation. Source code safely handles an empty
session snapshot without calling player removal. A later disconnect is not attempted by reusing a completed request.

Feedback is limited to the submitting administrator's scoped kick commands (at most ten tracked requests).
Normal table rendering does not access TFS. Browser polling stops 15 seconds after command expiry if still uncertain,
with a verification warning rather than an invented offline/success result. Scheduler reconciliation and durable
audit continue independently after navigation or timeout. Admin/reason/source IDs and the exact result remain in
`game_character_kick_operations` and the bridge journal.
`already_offline`/`session_changed` are skipped outcomes, not claims of a new disconnection; `expired` and `review`
remain distinct. Missing/unknown receipts keep the reservation until verified; do not delete an uncertain record to retry.
`game_character_kick_operations` retains source IDs, admin/user/character association, reason and source command ID.

Guild changes, deletion scheduling/cancellation and ordinary profile/account actions never call this disconnect helper.
Live guild changes and final character-purge runtime integration remain separate work. IP bans remain a future feature.

Automated coverage includes orchestration/ACL/Livewire regressions, expiry-boundary unit tests, and the actual Nekiro
SQL adapter. The SQL adapter tests use in-memory SQLite by default. An optional local MariaDB run creates and drops
only uniquely named disposable `laac_ban_test_*` databases:

```bash
docker compose exec -T -e LAAC_TEST_MARIADB_BANS=1 php-fpm \
    php artisan test --filter=NekiroAccountBansTest
```

The opt-in test connection defaults to the development `app-db` root account. Override only through
`LAAC_BANS_MARIADB_HOST`, `LAAC_BANS_MARIADB_USER`, and `LAAC_BANS_MARIADB_PASSWORD` for dedicated test infrastructure;
never point it at production. It does not use the configured game connection or an existing database as its fixture.

Back up and restore LAAC and TFS coherently where possible. After any rollback, pause moderation writes, inspect
links and the operation journal, run a ban dry-run and real sync, and review divergences before resuming writes.
Dropping these tables while managed bans exist loses ownership/audit information and prevents automatic safe portal
restoration; a database rollback is not an unban procedure.
