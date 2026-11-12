# 10.2.7.4 — Ban Runtime and Administrative Kick Proof of Concept

Status: implemented in code; operator installation and live-server acceptance remain required. This retained design
plan describes the agreed scope. Current activation, result codes, limitations and recovery are documented in
[runtime bans](bans.md#runtime-enforcement-and-administrative-kick) and the
[bridge installation guide](../integrations/tfs/README.md#existing-installation-enable-account-bans-and-administrative-kick).
Guild runtime changes and character deletion integration are deferred to separate work.

## Scope and session policy

Deliver account ban imposition, shortening and lifting through the existing game bridge, plus manual character
kick from the Public User detail page and global Game Characters grid. Ban imposition includes town-temple relocation
and disconnection of all
affected online sessions. This PoC does not require TFS core changes.

Forced logout is authorized only for active-ban enforcement, final physical character deletion (future integration),
and the newly explicitly authorized administrative kick. Guild operations, deletion scheduling/cancellation and
ordinary account/profile changes must never disconnect players.

Manual kick runs without teleport; temple relocation belongs to the ban flow. Default staff protection
matches the intent of the existing TFS kick restrictions. Any staff override needs an explicit decision/permission,
not an implicit super-admin bypass.

## 1. Inventory and contracts

Use source-specific adapters behind application/package interfaces. Preserve existing permissions, managed-ban
rules, moderator character validation, identity fingerprints, source expiry semantics and history behavior.
Do not copy the stock /ban script verbatim: it ignores SQL write failure and disconnects only the named character.

Define allowlisted versioned operations, with tentative names:

- account.ban.impose.v1
- account.ban.shorten.v1
- account.ban.lift.v1
- character.kick.v1

Payloads contain scoped numeric source identities, expected identity/prior-ban fingerprint, reason, expiry and
the configured TFS moderator character. Ban expiry is an absolute source-compatible timestamp; zero means permanent.
No SQL/Lua fragments, paths, caller-selected procedures or teleport coordinates enter the envelope.
Actor/admin authorization is checked by LAAC; the source revalidates identity, staff restrictions and allowed state.

## 2. Durable LAAC orchestration

In an app transaction, persist the authorized business intent, requested fields, audit and immutable bridge command.
Do not claim that a queued command has already banned/unbanned/kicked anyone. Publish durably so a crash after local
commit cannot lose delivery. Reuse existing journals/reconciler rather than adding another queue.

For enhanced mode, TFS is the sole executor of these source writes. Do not retain parallel PHP and Lua writers for
the same requested operation or silently fall back to direct SQL when the bridge is unavailable.
Document explicit enablement/legacy mode and require fresh compatible capabilities before accepting enhanced work.

Preserve current Ban User/status-edit unification, shorten/lift controls and notification outbox. Generate business
emails once after confirmed source changes, not when submitting or on every reconciliation attempt.
Do not add an email for manual kick.

## 3. Source SQL handlers and execution evidence

Ship new installers under integrations/tfs/nekiro-1.5-8.6/sql; never replace existing live procedures.
A guarded transaction validates command scope/hash/deadline, target identity, expected ban state, staff and moderator,
then persists the ban change with durable command-linked evidence. Enforce shorten-only semantics and existing
history rules; never treat an expired/replaced ban as the original expected row.

Record the source write outcome atomically with the mutation. Separate persistent ban success from engine effect
progress: ban committed, relocation/save/disconnect pending or completed, and attention/rejection/skipped reasons.
Define exact source/local states before implementation; the existing generic applied/rejected receipt alone must
not conceal partial runtime completion.

Keep source permissions least-privileged: installer DDL, engine procedure/source privileges, LAAC narrowly scoped
command publishing/read access. Procedures use static statements, never arbitrary payload SQL.

## 4. Shared profile Lua helpers

Keep the generic dispatcher business-neutral. Add a small profile-owned runtime helper and ban/kick handlers.
Reuse Game.getPlayers(), player:getAccountId(), getGuid()/runtime identity, getTown():getTemplePosition(),
teleportTo(), save() and remove().

Snapshot session identities before iteration and re-resolve each target before use. Account bans cover all online
sessions, including multiple characters; handle clones explicitly or refuse unsupported configurations.
Never reuse player userdata after removal.

Validate command/authority evidence before disruptive effects. The restricted helper accepts only a validated
ban or administrative-kick context; guild handlers must not acquire an unrestricted disconnect primitive.

## 5. Ban execution with teleport

1. Source handler validates and commits the ban plus its operation evidence.
2. Lua rereads the active source ban and expected fingerprint before enforcement.
3. Resolve every current session of the account.
4. Obtain that character's own town-temple position from the engine; never change town/vocation.
5. Teleport, check the result, explicitly save and check the result, then force disconnect.
6. Inspect session absence and persist per-target/aggregate outcome.
7. LAAC consumes the result, refreshes ban projections and finalizes or reports remaining enforcement work.

Already-offline accounts need no relocation and can complete successfully. No expiry/unban/shortening action
teleports players. A failed temple lookup, teleport or save must be recorded, not represented as full success.
For an active ban, a relocation failure must not leave the player online indefinitely: prioritize disconnection,
retain the ban and surface the warning. SQL and engine effects are not one rollbackable transaction.

Do not assume remove() returning true proves final logout persistence. Test custom logout hooks and checked-save
behavior without turning this small PoC into guild memory synchronization.

## 6. Recovery and external changes

A timeout is unknown, not permission to undo a ban or repeat all effects. Immutable redelivery and command-linked
source evidence distinguish a previous commit from an unrelated pre-existing ban. Resume only unfinished phases.

Unban/expiry/replacement before delayed enforcement must prevent an obsolete kick. A committed ban may already
have been superseded: preserve historical operation evidence while publishing the current source state.
Concurrent shorten/lift and enforcement require explicit ordering and fresh checks; do not block safe unban forever
merely because relocation diagnostics remain pending.

Retain periodic ban sync for external changes, expiry and source-authoritative reconciliation. Define how external
active bans receive enforcement without a second independent writer. Batched source-side reconciliation may reuse
the helper; it must revalidate active bans, be configurable and bounded.

Avoid duplicate teleport/kick against a new session after replay or restart. Manual kick needs a short TTL and
source session execution evidence so completed/expired/uncertain old requests cannot blindly kick a later session.

## 7. Admin manual kick UI

Add Kick from game under the existing per-character Actions dropdown in:
Public Users -> View -> Game Characters and the standalone Game Characters listing.

Both grids expose the same authorized action regardless of the LAAC online snapshot. No bulk/account-wide kick.
Detailed diagnostics stay in the operation journal; grid feedback uses temporary polling and notifications,
not permanent Last kick / Kick result / Kick command columns. Global moderation also covers unlinked characters
after verifying their current source identity; per-user controls retain the explicit ownership check.

- Dedicated permission, proposed game.characters.kick, plus Public User view access.
- Required confirmation and audit reason, limited consistently with storage.
- Show selected character clearly; default manual behavior has no temple relocation and creates no ban.
- Revalidate current compatible owner/account/source identity and permission on submission.
- Staff/protected targets are denied by default; hidden public visibility alone is not staff protection.
- Old public online snapshots do not decide authorization or execution. TFS determines actual online state.
- Offline target returns a harmless already-offline result, not a fabricated successful disconnection.
- Display queued/waiting, disconnected, already offline, expired/rejected and verification-needed results honestly.
- Bound request rate and reject duplicate pending kicks to reduce accidental spam.
- Record admin, public user, source character/account, reason, command ID and outcome, without credentials.

## 8. Sync ownership and UI consistency

TFS owns actual bans; LAAC owns requested operations, actor/reason audit, notifications and enforcement diagnostics.
Sync and command finalization use shared projection rules. Preserve local-owned fields and do not infer a command's
completion solely from coincidentally matching source values.

Coordinate snapshots begun before a confirmed write so stale publication cannot regress newer state.
A source outage/partial response never means all bans vanished. Keep supported-field/explicit-null semantics clear.

Public banned views/badges and account restriction behavior continue to derive from the existing confirmed-ban flow.
Review the current pending-intent constraints so known source ban commits can be managed while enforcement is incomplete.

## 9. Diagnostics, configuration and deployment

System Status must list ban/kick capabilities separately from ping and report their actual readiness.
Keep existing bridge settings; add only necessary enhanced-mode, temple/enforcement and bounded-work options.
Default ban relocation is enabled for the new ban path; manual kick does not relocate.
Do not promise zero latency: healthy execution is expected within bridge polling/processing delays.

Ship SQL and Lua files with exact source/destination paths, procedure grants, GlobalEvent wiring and any genuinely
required login integration in the bridge README itself. Avoid introducing a universal login gate unless this PoC
actually needs it. Existing TFS ban checks remain authoritative; verify reconnect paths with the runtime enforcement.

Describe safe activation, rollback/maintenance, old/new writer modes and pending-command drain/reconciliation.
No installer is automatically executed against the operator's game database.

## 10. Tests and delivery order

Automated tests:
- App authorization, enum validation, pending/outbox durability, all three ban actions and existing status-edit flow.
- Lua mock tests for all-account session coverage, per-character temple, save/teleport/kick failures and offline no-op.
- Disposable MariaDB tests for static guarded procedures, exact prior state, replay, scope, SQL failure and concurrency.
- Ban sync race/recovery, one-time notifications, partial engine outcomes and current-state projection.
- Both Filament grids expose authorized actions with mandatory reason, without technical kick columns or bulk actions.
- Staff restrictions, source identity changes, short TTL, duplicates, restart and no kick after obsolete commands.
- Negative tests ensuring shorten/lift and all unrelated handlers do not invoke the disconnect helper directly.

Live acceptance:
- Online/offline temporary/permanent ban, all-account sessions, correct town-temple position, no death/item/XP loss.
- Reconnect blocked, natural logout does not erase ban or a changed password.
- Shorten/lift before delayed execution, missing temple, custom logout hooks, stopped consumer and lost response.
- Manual kick online/offline: one selected character only, no teleport, no ban, other account sessions unaffected.
- Restart/replay and SQL error: no blind mutation or duplicated mail/effect.
- Existing guild handlers and offline workflows retain their behavior.

Implementation order:
1. Freeze payload/result/phase contracts and explicit enhanced-mode behavior.
2. Add source procedures, Lua helpers and capabilities with focused tests.
3. Connect all three existing ban use cases and durable confirmation/notification flow.
4. Add the permission-controlled admin character kick action.
5. Run PHP/Lua/MariaDB/frontend quality and operator smoke tests.
6. Update bans/admin/bridge/deployment/functional docs and roadmap.

Deferred: live guild synchronization without disconnects, final character-purge runtime integration, general
password/session policy changes, IP-ban management and a public general-purpose game administration interface.
