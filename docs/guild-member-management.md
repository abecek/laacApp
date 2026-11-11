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

The source owner ID, not a rank called Leader or a level-three rank alone, defines leadership. The Nekiro profile
uses authority levels 1 and 2 for destination ranks and requires exactly one destination rank of that level.
Custom rank names remain untouched. Definition edits and war writes are not implemented. Leadership transfer and
delayed dissolution use [separate lifecycle actions](guild-leadership-and-deletion.md). Protected staff characters
and characters pending deletion cannot be mutated through this workflow.

The target must remain **offline** until confirmation. The authorizing officer may be online. Leave acts as the
owned target itself; other actions require an explicit owned authorizing character in the confirmation modal.
Lower-ranked alts cannot inherit another character's authority. Multiple eligible characters on one account are
supported. Verified active portal status, current compatible account ownership and current source roles are checked
again at submission; the SQL handler repeats engine-side ownership, lifecycle, role and membership checks.

Active source wars block Leave and Kick. Pending or ended wars do not. Rank changes do not declare/end wars or
rewrite their participants/history. A banned actor cannot perform changes; a banned target may still be removed
by an otherwise authorized officer. No premium/level joining requirements are applied to leaving/removing members.
Waiting dissolution permits Leave but blocks Kick and rank changes; issued lifecycle commands reserve affected
characters until their outcome and publication are confirmed.

## Consent, source execution and confirmation

1. The modal requires an explicit confirmation checkbox and, for officer actions, an actor selection. Validation
   stays in the themed form; browser-native required-field messages are not used.
2. LAAC stores an immutable bridge intent plus `guild_member_operations` business record in its app transaction.
3. `guild_character_reservations` reserves targets across member changes, portal admissions and lifecycle commands.
   A transfer reserves both changing characters; dissolution reserves its current source members. Reservations
   use full server/driver/profile/character scope, not guild scope alone. Legacy processing admissions are checked
   as well; no automatic backfill/reset of their uncertain state is attempted.
4. Lua advertises `guild.leave.v1`, `guild.kick.v1` and `guild.rank.change.v1` only after installing the compatible
   profile handler. It checks actual online GUIDs and calls the single versioned SQL procedure synchronously.
5. SQL locks the command, guild/player/member/rank records; validates the immutable expected guild creation/owner,
   target account and original rank; then atomically changes membership and writes its acknowledgement.
6. After source success, LAAC refreshes guild projections and verifies the removal/new rank before finalizing the
   business record, audit and reservation release. It never reruns a confirmed source mutation to repair a read model.

My Account character-row action menus open the same Leave modal. Guild cards contain no departure controls.
The leader control is disabled with an explanation.
The member page displays unresolved operations for as long as they remain pending. Terminal success/rejection
messages appear for five minutes after the latest operation update, including across polling/page reloads; the
durable operation history is retained. When a previously authorized viewer
loses their last guild character, polling returns them to My Account rather than exposing the remaining roster.
An initially unauthorized visitor is forbidden. Management remains gated by `GAME_GUILDS_ENABLED`,
`GAME_GUILDS_MANAGEMENT_ENABLED`, `GAME_BRIDGE_ENABLED` and the advertised operation capability.
The existing `GAME_GUILDS_REQUESTS_PER_HOUR` allowance applies; no new queue worker or scheduler is introduced.

## Failure and recovery

- Source rejection (online, changed ownership/rank/leader, active war, bans or invalid destination ranks) changes
  nothing in membership. LAAC records the rejection and releases the target reservation after receiving it.
- Online rejection is **not** an automatic wait-for-logout job. Log the target out and explicitly submit again.
- A delivery/commit timeout is an unknown outcome, not a rejection. Keep the original command and reservation;
  `game:bridge:reconcile` reads its source result before attempting identical-envelope redelivery.
- After source success plus projection failure, the operation stays processing with the known applied result.
  Reconciliation retries local refresh only. Do not delete a reservation to unblock a second mutation.
- A failed SQL statement rolls back membership and acknowledgement together. The same command may be retried.
- Unlinking/restoring accounts, native guild mutations, character deletion and DB restores can invalidate local
  observations. Expected source identities reject stale writes; uncertain/restored journals require operator review.
- A target can leave/rejoin through another tool. Nekiro has no membership-generation timestamp, so expected rank,
  account and guild birth checks cannot prove uninterrupted membership (an ABA transition). Use short TTLs and
  coordinate other source writers/restores; this is not an engine-wide transaction coordinator.
- Recruitment history, invitations and guild metadata are not silently purged when a member leaves/is removed.
  No membership-change emails are sent by this workflow.

Source Lua errors retain `[COMMAND_ULID][LAAC bridge][ERROR]` correlation. Requested/completed/rejected actions are
recorded in Guild Operations with the bridge ID, actor/target IDs and before/after data; requested records also
capture character names. Game Bridge Operations retains delivery, acknowledgement and reconciliation diagnostics.

## Engine cache boundary

Only offline target membership/rank assignments are changed. The target loads its current membership and the
existing rank definition on next login. No online player's guild/rank object or definition is rewritten by SQL.
In inspected Nekiro, the displayed guild member count is cached on the shared guild object and refreshed while a
guild member logs in. After an offline departure/removal, already-online players may temporarily see an old count
in character look text. LAAC's count comes from its refreshed database projection and is independent of that cache.
TODO: a future engine integration may explicitly refresh cached counts; this minor does not patch the TFS core.
Complete the live-server/client tests before enabling on a custom server.

## Deployment and functional checks

Run LAAC migrations. Copy/install `004_guild_member_change.sql` in the **game** database, grant TFS EXECUTE on
`laac_bridge_guild_member_change_v1` plus required source DML, copy `guild_member_change.lua` and the updated
`laac_bridge.lua`, then reload GlobalEvents. Keep all existing bridge files/settings. See the
[profile installer](../integrations/tfs/nekiro-1.5-8.6/README.md). No TFS schema/core changes are installed automatically.

1. Verify all three capabilities in System Status. Old/missing handlers must reject new requests without intents.
2. Leave as an offline member and vice-leader; verify source removal, portal refresh and correct client state on login.
3. Try leaving/kicking/promoting the leader; try a member alt on an officer's account. Verify no source mutation.
4. Kick a member as vice-leader; reject kicking another vice-leader. Promote/demote as leader; verify native rank names.
5. Repeat with online targets (including logging in between modal opening and execution), deleting/protected targets,
   banned actors, changed target accounts/roles and active source wars. An online officer alone must not block success.
6. Open a modal, revoke the selected actor's authority in TFS, then submit. Verify rejection and unchanged membership.
7. Stop/restart the consumer, repeat delivery, simulate a source SQL error and fail local refresh after source success.
   Verify one mutation, durable pending status and no blind replay or forced reservation release.
8. Request competing changes/admission for the same character; verify one reservation. Check mobile modals, keyboard
   confirmation, action menus, pagination and redirection after the viewer's last member leaves.
