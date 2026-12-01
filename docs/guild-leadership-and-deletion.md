# Guild leadership, succession and dissolution

These workflows use the optional [game bridge](../integrations/tfs/README.md). TFS remains authoritative for
ownership, membership, ranks, bans and online state. Runtime v2 requires the supplied engine refresh extension;
guild changes never kick players or depend on a scheduled restart.
Install the profile's SQL/Lua handlers before enabling actions; a successful ping alone does not prove their presence.

## Voluntary transfer

The current verified, active leader uses **Manage guild → Transfer leadership**, selects an eligible current
vice-leader and confirms the current password, enabled TOTP and confirmation checkbox. The recipient does not accept
a second request. The new leader receives the existing level-three rank; the previous owner receives the existing
level-two rank. Rank IDs/names are per guild; authority is not inferred from their numeric IDs or labels.

Runtime mode permits both changing characters online and refreshes their state without logout. Explicit legacy
v1 mode requires both offline; a conclusive online rejection in that mode requires a new voluntary attempt.
Ban, deletion, protected group, ownership/account/rank/incarnation changes and conflicting operations reject stale
consent. A current source candidate need not have a LAAC account. Arbitrary rank definitions remain outside this workflow.

## Automatic succession after an indefinite ban

`game:guilds:process-lifecycle` checks current source bans independently of the ban snapshot schedule. Only an actual
indefinite TFS account ban (`expires_at=0`) on the current owner triggers succession. Temporary bans or a standalone
portal Banned status do not. LAAC-origin and external source bans follow the same rule.

Eligible candidates are current vice-leaders, excluding banned, deleting, protected or departed characters. There is
no LAAC account/import, founder-level or premium requirement. Selection uses **continuous guild membership**, not
time holding vice-leadership:

1. If every eligible candidate has reliable membership dates, choose the earliest date, then highest current TFS
   level, then lowest numeric TFS character ID.
2. If even one eligible candidate has an unknown date, rank the **whole eligible pool** by highest current TFS level,
   then lowest numeric TFS character ID. Never mix known dates and invented import timestamps.

The source schema for TFS 1.5 downgrade by Nekiro (8.60) has no membership start timestamp. LAAC records
reliable tenure only from an acknowledged bridge join's source `completed_at`, tied to that guild's source
creation identity. Initial imports remain unknown. Observed absence, moving guilds or a new guild incarnation
clears continuity. A leave/rejoin entirely between snapshots is not observable; this source limitation cannot be
repaired by guessing dates. Such external writes/restores require coordination.

The exact ban tuple (owner, start, moderator, reason fingerprint), guild incarnation and candidate pool accompany the
command. SQL independently verifies current ban, memberships, levels, eligibility and selection before changing owner.
Repeated scans do not repeat a completed transfer. Removing/changing a ban before dispatch invalidates unsent consent;
unbanning a former owner never reverses a completed transfer.

An online selected candidate is **not** replaced with a lower-priority candidate. Runtime mode supports online
successors; explicit legacy mode waits after a conclusive online rejection. With no eligible vice-leader, the guild
remains intact and enters a leadership-attention state. Members see a help message and **Contact support** on its public
profile; the support form uses the authorized `guild-leadership` template. Outsiders do not see this internal warning.
An authorized administrator may select any eligible current member and must provide an audit reason.

## Delayed dissolution

The current leader can request dissolution even with members. Confirmation shows the member count and consequences,
requires current password/TOTP and schedules execution after `GUILDS_WARS_LIFECYCLE_NOTICES_DISSOLUTION_DELAY_TIME` (default **24**, 1–8760).
The separately permission-controlled admin action also requires a reason and uses the same delay and war safeguards.

An active source war blocks scheduling and execution, including normal admin intervention. If a war starts during the
delay, the request waits until it ends. Pending/ended wars are retained as history, not deleted as a side effect.

While waiting, new invitations, applications/admissions, rank changes and transfers are blocked. **Leave guild** remains
available subject to its war/owner safeguards and legacy offline requirement where selected.
The current leader or an authorized administrator may cancel while the intent is waiting and **no source command
has been issued**. After dispatch, do not reset local state
to cancel an uncertain command. Current actor authority, source identity/owner, war state and conflicts are rechecked
when due; loss of actor authority rejects unsent consent.

Runtime execution supports online members and clears their guild state through the native extension. In legacy
v1 mode all members must be offline, checked in Lua and `players_online`; online rejection causes a retry, not a kick.
The atomic source handler removes native invitations, memberships, ranks and the guild alongside execution evidence;
runtime acknowledgement follows successful engine refresh.
It does not delete player records, recorded wars/frags or unrelated guilds. LAAC then publishes a complete guild snapshot
and archives the dissolved identity. Scheduling alone does not mean deletion has happened. No guild emails are sent.

## Administrator controls

**Users → Guilds → View** exposes transfer, dissolution and cancellation with dedicated permissions:

- `game.guilds.leadership.manage`: choose any eligible current member as successor, including an ordinary member;
- `game.guilds.delete`: schedule/cancel dissolution, with a mandatory reason;
- `game.guilds.view`: access the resource; settings/avatar editing retains its separate existing permissions.

Permissions are rechecked at submission and delayed dispatch; hiding a button is not an authorization boundary.
The source must explicitly advertise `guild.lifecycle.admin.v2` (v1 in legacy mode) using `allow_admin_guild_ops=true` in
`bridge-settings.lua`. This is a trust grant to authorized LAAC admins, not a way to bypass bans, action rules,
source identity or active wars. Disable that option if source operators do not want portal administration authority.
The local grid/detail show pending state, dissolution due date, leadership attention and archival timestamps.

## Character deletion and externally deleted guilds

The source deletion adapter rejects both the initial deletion request and final purge of a current guild owner.
Transfer leadership or dissolve the guild first. Shared character reservations prevent overlapping portal deletion,
admission and member/lifecycle operations from issuing conflicting commands.

**Important:** the source schema for TFS 1.5 downgrade by Nekiro (8.60) declares
`guilds.ownerid → players.id ON DELETE CASCADE`. Deleting a leader directly in TFS can delete their
guild/dependent records. LAAC-only guards cannot prevent another tool or privileged operator doing this. Prefer
lifecycle operations through LAAC; source-wide prevention needs separate engine/DB work.

A successful **complete guild publication** establishes disappearance; timeouts, failed queries and bounded-read errors
never mean that guilds were deleted. Missing identities receive a permanent local `deleted_at` tombstone and disappear
from public listings/profiles, account cards, character guild links, public avatars and actionable recruitment.
Unsent lifecycle intents become `external_deleted`; processing/unknown bridge commands remain available for actual
result reconciliation. Recruitment follows its existing supersession rules. No new successor or guild is fabricated.

Admin audit/history and private avatar metadata/files remain retained for authorized inspection; archival does not
purge them or expose them publicly. A restored identical deleted identity stays non-public rather than silently
resurrecting. A source ID reused with a different creation timestamp is a new local incarnation. Reusing both ID and
the identical birth timestamp cannot be distinguished by this legacy schema; coordinate DB restores with the bus.

## Scheduling, evidence and recovery

```dotenv
GUILDS_WARS_LIFECYCLE_NOTICES_AUTOMATION_ENABLED=true
GUILDS_WARS_LIFECYCLE_NOTICES_DISSOLUTION_DELAY_TIME=1d
```

`GUILDS_WARS_LIFECYCLE_NOTICES_AUTOMATION_ENABLED` controls new lifecycle requests and processing. The minute scheduler runs a fair bounded
scan (up to 100 current guilds and 100 due intents per pass); large catalogs may take several passes. Public guild/war
visibility flags do not stop automatic source checks. Keep the bridge and Laravel scheduler running; no queue worker
is needed. Run a manual pass with:

```bash
bin/artisan game:guilds:process-lifecycle
bin/artisan game:bridge:reconcile
```

Disabling lifecycle stops new dispatch but does not cancel issued commands; normal bridge reconciliation still
collects their results. Disabling the bridge also stops delivery/reconciliation, not source commands already queued.
For maintenance, coordinate both applications. See the bridge guide for restore/clock/TTL requirements.

`guild_lifecycle_operations` stores consent and outcome; one active guild key serializes conflicting operations.
`guild_character_reservations` holds affected character identities until a conclusive result and local finalization.
Guild Operations records request, dispatch, cancellation, attention, invalidation and completion/rejection with
lifecycle/bridge IDs, mode, expected owner/target, reason and due date. Passwords and TOTP never enter the journal.

Source mutation and execution evidence commit atomically in one versioned procedure CALL. SQL failure rolls both back.
Runtime mode acknowledges only after native memory refresh; [runtime recovery](guild-runtime.md) preserves committed
work across native failures, TTL and process restarts. Legacy mode acknowledges its offline SQL mutation directly.
Timeout/unknown results retain the original immutable command and reservations. **Source success plus local sync
failure retries only publication**, never another transfer/delete. Conclusive automatic online/candidate/TTL rejections
may create a fresh command after revalidation; a source rejection is not an ambiguous timeout. Do not manually delete
reservations or reset journals to unblock the UI. A later external source change that prevents confirming an applied
result requires operator review, not an inferred second mutation.

## Guild houses and dissolution

For guilds with a source-confirmed guild house, use runtime mode and the house extension. Leadership changes,
including succession and administrator intervention, update the house representative in the same source transaction.
The engine refreshes the representative's identity and preserves the guild's contents, access lists, rent state,
and acquisition data. The bridge acknowledges leadership only after refreshing both the house and guild in memory.
LAAC uses the acknowledged command's transfer journal to refresh only the affected houses, along with the guild
publication. An incomplete house publication is retried through reconciliation of the same confirmed command.
The account's **My houses** section refreshes when the browser tab becomes visible again.
If the online former leader is still inside a transferred house and loses access, the bridge moves them to
the house exit or falls back to their town temple. A failed relocation logs
`former_leader_relocation_unconfirmed` and the committed transfer can still complete.

A guild with a source-confirmed guild house cannot schedule or complete dissolution. This also applies to
administrative requests. If the guild acquires a house during the delay, the pending dissolution is rejected.
The source procedure checks ownership again while holding the guild row, which also serializes source house purchases.

If a guild is deleted outside LAAC, its house is held out of the market and native rent. Affected offers close
and their reservations go through confirmed refunds. A successful guild synchronization archives the missing
guild and removes it from public views. The engine continues to apply normal house-entry rules while the hold
is active. Review the contents and access lists before clearing the owner with the profile's native house tools.
Verify that the change and item relocation are saved. Stop TFS
for the source review and release. Once the house has no owner, native auction or held auction escrow, an
authorized source operator can record the review and release the hold.
Use the revision recorded in the active hold, which predates clearing the owner's GUID.

```sql
CALL laac_release_house_market_hold(<house_id>, <ownership_revision>, '<reviewer>', '<reason>');
```

The source retains the hold and its release evidence. Synchronize houses after restarting TFS. The held house's
admin detail page displays these review steps.

## Functional checks

Use disposable guilds/accounts and a source backup. Automated tests do not replace live TFS/client checks.

1. Transfer as leader to an online vice with password/TOTP; verify both source ranks, owner, public/account links and
   immediate client state without logout. Wrong credentials, ordinary members and foreign targets leave no new intent.
2. Keep both changing characters and other guild members online. Verify native refresh and one orange message per
   recipient. In legacy mode, changing online characters still block the SQL-only operation.
3. Apply an actual permanent ban externally and through LAAC. Test reliable tenure, one unknown tenure, equal levels,
   unlinked vices, excluded candidates and repeated scans. Unbanning the former leader must not reverse success.
4. Remove all eligible vices. Verify the member-only warning/support template and admin recovery to an eligible member;
   reject missing permission/reason, ineligible targets and an unavailable administrative capability.
5. Schedule dissolution; test configured delay, waiting-state restrictions, permitted Leave and leader/admin cancellation.
   After dispatch cancellation is unavailable. New active wars block execution; online members do not in runtime mode.
6. Verify dissolution removes only the intended source guild and projections; preserve wars/frags and admin audit.
   Test externally deleting the leader/guild, successful complete sync versus read failure, and hidden archived routes.
7. Try deleting the leader character before/after transfer; try competing member/admission/deletion commands, revoked
   ownership/admin permission, repeated delivery and a local publication failure after source success.
8. Check modal validation, translated PL/EN/BR text, keyboard/touch controls and responsive layouts. Confirm that staff
   IDs, ban fingerprints and private candidate metadata are not disclosed on public pages.

Regression suites: `GuildSuccessionPolicyTest`, `GuildLifecycleTest`, `NekiroGuildIntegrationTest`,
`GuildMigrationMariaDbTest`, `GuildLifecycleMariaDbTest` and `tests/Integration/TfsBridge/lifecycle.test.lua`.
MariaDB tests opt in using the flags described in the [bridge guide](../integrations/tfs/README.md#tests) and
[guild migration check](guilds.md#functional-checks); they create/drop only randomly named disposable schemas.

House rent uses the currently confirmed leader's bank for a guild-owned house. A pending attempt is
reconciled before a later attempt can charge a new representative. See [house rent](houses.md#laac-rent).
