# Guild member management

Guild membership changes use the optional [game bridge](../integrations/tfs/README.md). The public guild page links
to `/account/guilds/{guildId}/members`, with localized equivalents. Officers see the private synchronized roster;
ordinary members see only their own characters. No portal account IDs, emails or private account metadata are shown.
The roster uses the shared rank/first-observed ordering and compact pagination (25/50/100).

## Available actions

| Action | Character authorized to act | Target |
| --- | --- | --- |
| Leave guild | The owned leaving character | Ordinary member or vice-leader; never the actual owner |
| Kick member | Actual leader | Ordinary member or vice-leader |
| Kick member | Vice-leader | Ordinary member only |
| Promote to vice-leader | Actual leader | Ordinary member |
| Demote to member | Actual leader | Vice-leader |

The source owner ID, not a rank called Leader or a level-three rank alone, defines leadership. The profile for
TFS 1.5 downgrade by Nekiro (8.60) uses authority levels 1 and 2 for destination ranks and requires exactly one
destination rank of that level. Membership actions preserve custom rank names. [Guild settings](guilds.md),
[war actions](guild-wars.md), and [leadership transfer and dissolution](guild-leadership-and-deletion.md) use
separate workflows. Protected staff characters and characters pending deletion are ineligible for these
membership actions.

With the **TFS Bridge** guild write backend (the default), targets and officers may be online; the engine refresh extension
and v2 bridge handlers are required. Legacy v1 mode requires the target to stay offline until confirmation.
See [runtime integration](guild-runtime.md) for installation, notices and recovery. Leave acts as the
owned target itself; other actions require an explicit owned authorizing character in the confirmation modal.
Lower-ranked alts cannot inherit another character's authority. Multiple eligible characters on one account are
supported. Verified active portal status, current compatible account ownership and current source roles are checked
again at submission; the SQL handler repeats engine-side ownership, lifecycle, role and membership checks.

Active source wars block Leave and Kick. Pending or ended wars do not. Rank changes do not declare/end wars or
rewrite their participants/history. A banned actor cannot perform changes; a banned target may still be removed
by an otherwise authorized officer. No premium/level joining requirements are applied to leaving/removing members.
Waiting dissolution permits Leave but blocks Kick and rank changes; issued lifecycle commands reserve affected
characters until their outcome and publication are confirmed.

The member-management roster hides mutation actions and displays **Guild operation in progress** for reserved
characters, including pending admission, membership and lifecycle operations. Processing admissions without a
reservation are guarded too. These checks use the same source scope as backend reservation enforcement and are
batched for the displayed page. A successful TFS action does not release the guard until LAAC has finalized its
confirmation. Roster polling reads local state; it does not reconcile commands or replace the scheduler.

## Consent, source execution and confirmation

1. The modal requires an explicit confirmation checkbox and, for officer actions, an actor selection. Validation
   stays in the themed form; browser-native required-field messages are not used.
2. LAAC stores an immutable bridge intent plus `guild_member_operations` business record in its app transaction.
3. `guild_character_reservations` reserves targets across member changes, portal admissions and lifecycle commands.
   A transfer reserves both changing characters; dissolution reserves its current source members. Reservations
   use full server/driver/profile/character scope, not guild scope alone. Legacy processing admissions are checked
   as well; no automatic backfill/reset of their uncertain state is attempted.
4. Lua advertises `guild.leave.v2`, `guild.kick.v2` and `guild.rank.change.v2` only with the native refresh API and
   compatible SQL routines. Legacy handlers advertise their separate v1 capabilities.
5. SQL locks the command, guild/player/member/rank records; validates the immutable expected guild creation/owner,
   target account and original rank; then atomically changes membership and records execution evidence.
   Runtime mode acknowledges success only after native memory refresh, never just after SQL commit.
6. After source success, LAAC refreshes guild projections and verifies the removal/new rank before finalizing the
   business record, audit and reservation release. It never reruns a confirmed source mutation to repair a read model.

My Account character-row action menus open the same Leave modal. Guild cards contain no departure controls.
The leader control is disabled with an explanation.
The member page displays unresolved operations for as long as they remain pending. Terminal success/rejection
messages appear for five minutes after the latest operation update, including across polling/page reloads; the
durable operation history is retained. When a previously authorized viewer
loses their last guild character, polling returns them to My Account rather than exposing the remaining roster.
An initially unauthorized visitor is forbidden. Management remains gated by `GUILDS_WARS_GUILDS_PUBLIC_ENABLED`,
`GUILDS_WARS_GUILDS_MANAGEMENT_ENABLED`, `GAME_BRIDGE_ENABLED` and the advertised operation capability.
The existing `GUILDS_WARS_ADVANCED_GUILD_REQUESTS_PER_HOUR` allowance applies; no new queue worker or scheduler is introduced.

## Failure and recovery

- Source rejection (changed ownership/rank/leader, active war, bans or invalid destination ranks) changes
  nothing in membership. LAAC records the rejection and releases the target reservation after receiving it.
- Legacy v1 online rejection is **not** an automatic wait-for-logout job. Log out and submit again in that mode.
- Runtime refresh failure after SQL commit keeps the original command pending; retries repeat only the read-side
  refresh. TTL does not invalidate confirmed execution evidence. Never release reservations to bypass this phase.
- A delivery/commit timeout is an unknown outcome, not a rejection. Keep the original command and reservation;
  `game:bridge:reconcile` reads its source result before attempting identical-envelope redelivery.
- After source success plus projection failure, the operation stays processing with the known applied result.
  Reconciliation retries local refresh only. Do not delete a reservation to unblock a second mutation.
- A failed SQL statement rolls back membership and acknowledgement together. The same command may be retried.
- Unlinking/restoring accounts, native guild mutations, character deletion and DB restores can invalidate local
  observations. Expected source identities reject stale writes; uncertain/restored journals require operator review.
- A target can leave/rejoin through another tool. The source schema has no membership-generation timestamp, so expected rank,
  account and guild birth checks cannot prove uninterrupted membership (an ABA transition). Use short TTLs and
  coordinate other source writers/restores; this is not an engine-wide transaction coordinator.
- Recruitment history, invitations and guild metadata are not silently purged when a member leaves/is removed.
  No membership-change emails are sent by this workflow.

Source Lua errors retain `[COMMAND_ULID][LAAC bridge][ERROR]` correlation. Requested/completed/rejected actions are
recorded in Guild Operations with the bridge ID, actor/target IDs and before/after data; requested records also
capture character names. Game Bridge Operations retains delivery, acknowledgement and reconciliation diagnostics.

## Engine cache boundary

Runtime v2 uses the native extension to reconcile online guild/rank objects, counts, channels and client emblems
after the source transaction. It never saves, teleports or disconnects players. Legacy v1 is SQL-only: offline
targets reload on login and already-online players can retain old cached counts. See [runtime integration](guild-runtime.md).

## Deployment and functional checks

Install the native extension, source SQL and complete Lua set from the
[bridge installer](../integrations/tfs/README.md#guild-runtime-installation). Keep existing handlers/settings.
No TFS schema/core change is installed automatically. Complete the [online-client checks](guild-runtime.md#functional-acceptance).

1. Verify all three capabilities in System Status. Old/missing handlers must reject new requests without intents.
2. Leave as an online member and vice-leader; verify source removal, portal refresh and immediate client state.
3. Try leaving/kicking/promoting the leader; try a member alt on an officer's account. Verify no source mutation.
4. Kick a member as vice-leader; reject kicking another vice-leader. Promote/demote as leader; verify native rank names.
5. Repeat with online targets (including logging in between modal opening and execution), deleting/protected targets,
   banned actors, changed target accounts/roles and active source wars. An online officer alone must not block success.
6. Open a modal, revoke the selected actor's authority in TFS, then submit. Verify rejection and unchanged membership.
7. Stop/restart the consumer, repeat delivery, simulate a source SQL error and fail local refresh after source success.
   Verify one mutation, durable pending status and no blind replay or forced reservation release.
8. Request competing changes/admission for the same character; verify one reservation. Check mobile modals, keyboard
   confirmation, action menus, pagination and redirection after the viewer's last member leaves.
