# Bridge installation for TFS 1.5 downgrade by Nekiro (8.60)

Read the [generic protocol, security and recovery guide](../README.md) first. This profile supports MariaDB
10.6+ and the source schema for TFS 1.5 downgrade by Nekiro (8.60), including `players`, `accounts`, `guilds`,
`guild_ranks`, `guild_membership`, `guild_invites`, `players_online`, and `account_bans`. All source and bridge
tables participating in writes must be **InnoDB**. Custom schemas require another handler/profile, not edits to
the generic dispatcher. `players_online` may use the engine's normal MEMORY storage; each handler's required
source/queue tables must be InnoDB. Missing or nontransactional required tables disable the advertised handler;
SQL also rechecks them before starting a write.

The default guild path is v2 runtime integration: install the native `Game.refreshGuild` extension and the full
SQL/Lua set below. See [the runtime prerequisites](../README.md#guild-runtime-installation).
Explicit legacy mode (`GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND=legacy`) retains offline-only v1 behavior.

See [communication, heartbeat and outage behavior](../../../docs/game-bridge-communication.md) for the meaning of
the timing settings below, including why a request can be accepted immediately after a crash but rejected later.

## 1. Prepare and install the SQL

Take a source DB backup. Use an installation administrator with CREATE TABLE, CREATE ROUTINE and INDEX privileges.
Install during maintenance: `009` builds an index on the command journal and may take time or wait for locks.
Recommended deployment: keep the SQL installers alongside the Lua integration in your TFS directory, under
`data/laac-bridge/sql/`. This makes installation possible on the game host without cloning the whole LAAC repository.
Create that directory and copy these files there (repository paths below are relative to the LAAC repository root):

| Repository file | TFS destination |
| --- | --- |
| `integrations/tfs/sql/001_bridge.sql` | `data/laac-bridge/sql/001_bridge.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/002_guild_join.sql` | `data/laac-bridge/sql/002_guild_join.sql` |
| `integrations/tfs/sql/003_ping.sql` | `data/laac-bridge/sql/003_ping.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/004_guild_member_change.sql` | `data/laac-bridge/sql/004_guild_member_change.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/005_guild_lifecycle.sql` | `data/laac-bridge/sql/005_guild_lifecycle.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/006_account_runtime.sql` | `data/laac-bridge/sql/006_account_runtime.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/007_guild_runtime.sql` | `data/laac-bridge/sql/007_guild_runtime.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/008_guild_activity.sql` | `data/laac-bridge/sql/008_guild_activity.sql` |
| `integrations/tfs/sql/009_bridge_metrics.sql` | `data/laac-bridge/sql/009_bridge_metrics.sql` |
| `integrations/tfs/nekiro-1.5-8.6/sql/010_guild_wars.sql` | `data/laac-bridge/sql/010_guild_wars.sql` |

On the game host, start in the **TFS root directory**, then run the files in order from the SQL directory.
Replace `GAME_DB_HOST`, `INSTALLER` and `GAME_DB_NAME` with actual values. Always explicitly select the
**game database**, not LAAC, with `-D`; omitting it causes `ERROR 1046: No database selected`.
Use `-p` without an inline password so the client prompts securely rather than storing it in shell history:

```bash
cd data/laac-bridge/sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_bridge.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 002_guild_join.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 003_ping.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 004_guild_member_change.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 005_guild_lifecycle.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 006_account_runtime.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 007_guild_runtime.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 008_guild_activity.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 009_bridge_metrics.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 010_guild_wars.sql
```

Install the complete sequence above. `009` creates `laac_bridge_metrics` and the `bridge_completed_metrics` index;
it does not change game ownership or membership.
The procedure scripts use MariaDB `CREATE OR REPLACE PROCEDURE`; rerunning installs the current definitions
without clearing data or routine-specific grants. The installer needs CREATE ROUTINE and ALTER ROUTINE rights.
Tables/indexes use `IF NOT EXISTS`, which does not reconcile a different existing table schema.
Stop TFS and LAAC bridge producers/schedulers during installation; the file set is not an atomic deployment.
SQL installation is manual; `artisan migrate` only creates LAAC's local journal/reservation columns.
TFS does not read or execute these SQL files automatically. Keep them outside any public web directory and do not
store passwords or database dumps beside them. Install only the scripts shipped for your selected profile.

TFS credentials need EXECUTE on `laac_bridge_guild_join_v1`, `laac_bridge_ping_v1` and
`laac_bridge_guild_member_change_v1` and `laac_bridge_guild_lifecycle_v1`,
SELECT/UPDATE on the command table, SELECT/INSERT/UPDATE
on heartbeat, SELECT on source predicate tables (including guild_wars), INSERT/UPDATE/DELETE on guild_membership
DELETE on guild_invites, UPDATE/DELETE on guilds and DELETE on guild_ranks for lifecycle actions. The procedure
uses SQL SECURITY INVOKER, not elevated definer privileges. Check engine-specific existing grants before restricting
them: normal TFS gameplay still needs its existing DB privileges.

Runtime creation also requires TFS EXECUTE on `laac_bridge_guild_create_v1` from `007` and INSERT on
`guilds` and `guild_ranks`. Its existing guild runtime grants cover membership, invitation cleanup,
execution receipts and notices. The handler advertises `guild.create.v1` only when its routine is installed.

For v2, also grant TFS EXECUTE on the four `laac_bridge_guild_*_v2` routines installed by `007`, and
SELECT/INSERT/UPDATE on `laac_bridge_guild_executions` and `laac_bridge_guild_notifications`.
Install `008` and grant TFS SELECT/INSERT/UPDATE/DELETE on `laac_bridge_ban_guild_refresh` for post-ban guild refresh.
For `009`, grant TFS SELECT/INSERT/UPDATE on `laac_bridge_metrics`; LAAC needs SELECT only on this table.
The same source DML/predicate grants apply. Do not grant these writes or routine execution to LAAC.

For wars, grant TFS EXECUTE on the seven operational routines from `010`: `laac_bridge_war_command_v1`,
`laac_bridge_war_ack_v1`, `laac_bridge_war_death_v2`, `laac_bridge_war_due_v1`,
`laac_bridge_war_end_locked`, `laac_bridge_war_notice_locked`, `laac_bridge_war_dissolve_locked`.
The internal locked helpers also require INVOKER execution rights.
Grant SELECT/INSERT/UPDATE on `laac_bridge_wars`, `laac_bridge_war_commands`, `laac_bridge_war_deaths`,
`laac_bridge_war_notices`, SELECT/INSERT/UPDATE on `guild_wars`, and SELECT/INSERT on `guildwar_kills`.
LAAC needs SELECT on `laac_bridge_wars` to verify source terminal proof; it must not mutate this ledger or execute
the routines. Normal engine gameplay privileges remain necessary.

LAAC runtime credentials need SELECT on commands and status. Grant INSERT and UPDATE for the command envelope
columns `id`, `protocol_version`, `server_key`, `profile`, `operation`, `payload`, `payload_hash`, `created_at`, and
`expires_at` when using MariaDB 10.6. The duplicate branch only sets `id=id`, but MariaDB checks UPDATE access for
the INSERT columns too. Verify these grants with both a new command and a replay. Keep command state and result
updates, procedure execution, and schema changes under engine or installer credentials as appropriate.
LAAC's other account/character features still require their separate existing source privileges. Prefer separate
runtime and engine accounts; never publish their passwords in these files.

### Optional financial schema for house auctions and player sales

Read-only catalogs do not need these tables. For `read_write`, install native patches 002, 003 and 004 as described in
the [house extension guide](../patches/house-auctions/README.md). Copy
`integrations/tfs/patches/engine-operations/001_engine_operations.sql` and both SQL files from
`integrations/tfs/patches/house-auctions/` into the same `data/laac-bridge/sql/` directory.
With TFS stopped, install the complete financial schema into the game database:

```bash
cd data/laac-bridge/sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_engine_operations.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_house_auctions.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 002_house_ownership.sql
```

These are native extension installers, not replacements for bridge `001_bridge.sql` or the sequence above.

## 2. Install the Lua files

For LAAC-managed auctions and player sales, complete the [native house installation and exclusive market handoff](../patches/house-auctions/README.md).
Read-only house catalogs require none of these housing write prerequisites.

Inside your TFS directory create `data/laac-bridge/`. Copy:

| Repository file | TFS destination |
| --- | --- |
| `../lua/bridge.lua` | `data/laac-bridge/bridge.lua` |
| `../lua/ping.lua` | `data/laac-bridge/ping.lua` |
| `../lua/notifications.lua` | `data/laac-bridge/notifications.lua` |
| `../lua/workload.lua` | `data/laac-bridge/workload.lua` |
| `lua/engine.lua` | `data/laac-bridge/engine.lua` |
| `lua/house_auctions.lua` | `data/laac-bridge/house_auctions.lua` |
| `lua/shop_delivery.lua` | `data/laac-bridge/shop_delivery.lua` |
| `lua/guild_messages.lua` | `data/laac-bridge/guild_messages.lua` |
| `lua/guild_notifications.lua` | `data/laac-bridge/guild_notifications.lua` |
| `lua/guild_activity.lua` | `data/laac-bridge/guild_activity.lua` |
| `lua/guild_ban_refresh.lua` | `data/laac-bridge/guild_ban_refresh.lua` |
| `lua/guild_runtime.lua` | `data/laac-bridge/guild_runtime.lua` |
| `lua/guild_wars.lua` | `data/laac-bridge/guild_wars.lua` |
| `lua/war_notifications.lua` | `data/laac-bridge/war_notifications.lua` |
| `lua/war_death_hook.lua` | `data/laac-bridge/war_death_hook.lua` |
| `lua/online.lua` | `data/laac-bridge/online.lua` |
| `lua/guild_join.lua` | `data/laac-bridge/guild_join.lua` |
| `lua/guild_member_change.lua` | `data/laac-bridge/guild_member_change.lua` |
| `lua/guild_lifecycle.lua` | `data/laac-bridge/guild_lifecycle.lua` |
| `lua/account_runtime.lua` | `data/laac-bridge/account_runtime.lua` |
| `lua/character_teleport.lua` | `data/laac-bridge/character_teleport.lua` |
| `lua/login_restrictions.lua` | `data/laac-bridge/login_restrictions.lua` |
| `lua/bridge-settings.lua` | `data/laac-bridge/bridge-settings.lua` |
| `lua/bootstrap.lua` | `data/laac-bridge/bootstrap.lua` |
| `lua/guild_refresh.lua` | `data/laac-bridge/guild_refresh.lua` |
| `lua/guild_rename.lua` | `data/laac-bridge/guild_rename.lua` |
| `lua/laac_bridge.lua` | `data/globalevents/scripts/laac_bridge.lua` |

Set `server` and `profile` in `bridge-settings.lua` to match LAAC (`primary`, `nekiro-1.5-8.6` by default).
For runtime wars, install the [required death-script call](../../../docs/guild-war-death-hook.md) as well.
The bootstrap loads war handlers/notifications; the death helper is loaded by the CreatureScript, not bootstrap.
`allow_guild_wars=true` permits capability advertisement only when the helper, SQL and native API are present.
`war_maintenance_batch=2` and `war_notification_batch=20` bound periodic work. Enable LAAC war writes only after
the live frag test. Missing SQL/native support leaves war operations unadvertised, not falsely successful.
Copy this file without renaming it. It contains no database credentials.
Copy `bootstrap.lua` alongside all modules before loading the entry script. The GlobalEvent adapter delegates
to it; settings, module initialization and periodic work are maintained in the bootstrap. Its explicit module list
keeps `online.lua` before guild handlers. Adding modules does not require editing the GlobalEvent adapter, but still
requires copying the files and reloading GlobalEvents/restarting TFS. Successful file loads are printed to the console
with `[bridge][LAAC bridge][INFO] Loaded: <path>`; no settings contents are printed and ticks do not repeat these logs.

### Register the TFS GlobalEvent

Copy [`lua/laac_bridge.lua`](lua/laac_bridge.lua) to `data/globalevents/scripts/laac_bridge.lua` in the TFS installation.
Add the following entry once inside `<globalevents>` in `data/globalevents/globalevents.xml`.

```xml
<globalevent name="LaacBridge" interval="2000" script="laac_bridge.lua" />
```

The interval is in milliseconds. Once the required Lua modules and SQL are in place, reload GlobalEvents or restart
TFS. The native extension is installed separately using the patches for the selected features.

### Workload settings

The supplied [bridge-settings.lua](lua/bridge-settings.lua) sets `batch=10` (range 1–100),
`tick_budget_ms=25` and `notification_batch=2`.
`workload.lua` uses the `engine.lua` millisecond clock wrapper (`os.mtime()`); deploy both with the current bootstrap.
The time budget cannot interrupt an active SQL call.

Console diagnostics are enabled by default (`diagnostics.enabled=true`). The bridge checks whether a summary
is due on metric publication passes, with `diagnostics.interval_seconds=300` (5 minutes).
The slow-command and slow-tick thresholds are `slow_command_ms=20` and `slow_tick_ms=50`.
Stored metrics publish every 60 seconds (`metrics_interval_seconds=60`), even with console diagnostics disabled.
Reports include the publication interval so LAAC can assess freshness correctly.
LAAC can retain samples and display charts without additional Lua handlers; see
[history settings](../../../docs/game-bridge-monitoring.md#history-and-charts).
See [workload rules](../../../docs/game-bridge-hardening.md#defaults-and-limits) and
[the operator's monitoring guide](../../../docs/game-bridge-monitoring.md) for tuning and interpreting results.

The runtime handler is advertised only with its SQL procedures, transactional tables and native API available.
If installed afterwards, reload the Lua scripts.
Load `online.lua` before the guild handlers; it centralizes the live GUID/guild offline checks. Review
`allow_admin_guild_ops` explicitly before granting the `guild.lifecycle.admin.v2` capability to LAAC administrators.
All engine calls are isolated in `engine.lua`; customize it for API differences. In-game text is a plain custom
English catalog in `guild_messages.lua`, delivered through `notifications.lua` in one orange console message.
A separate named third-person announcement is broadcast once on the guild's open channel; closed channels are not
reopened and a dissolved guild retains only personal notices.

### Planned Guild Wars death-script integration

War runtime handlers are not shipped yet. Their installation will also require the
[death-script hook](../../../docs/guild-war-death-hook.md), replacing only legacy war-frag recording inside the
existing `playerdeath.lua`. Loading the bridge GlobalEvent alone will not install that call. The dedicated guide
will contain the exact helper paths and replacement snippet with the runtime implementation; do not append a
second frag writer or enable war writes before that integration is installed and verified.

## 3. Enable LAAC

For activity notices and post-ban guild refresh, follow the
[activity behavior](../README.md#guild-activity-notifications). They use the native refresh
extension; the activity handler performs no membership SQL. The LAAC scheduler publishes notices every ten seconds.
Only online members receive notices and existing guild channels are never reopened.

Account runtime handlers require the source installation and grants documented in
[account runtime configuration](../README.md#account-bans-and-administrative-kick).
Character and account login restrictions use the native 005 reader, the shared bridge table and the
profile account runtime installer. The TFS game database user needs SELECT, INSERT and DELETE on
`laac_character_login_restrictions`. After deploying the patched binary, set `allow_login_restrictions = true`
in `bridge-settings.lua` to advertise the restriction, release and offline rename operations.

The shipped `allow_ban_management` and `allow_character_kick` settings default to true.
`enforce_external_bans` defaults to false: this optional synchronous SQL scan catches banned sessions not kicked
by their original ban writer, but may load the TFS DB and stall the engine. It is configured only in Lua, not LAAC
`.env`; disabling it does not disable LAAC ban sync or explicit ban/kick commands.
Install `006` before loading the consumer; the flags alone do not replace procedure/table compatibility checks.
They advertise `account.ban.impose.v1`, `account.ban.shorten.v1`, `account.ban.lift.v1` and `character.kick.v1`
only when enabled and compatible. Runtime bans use engine memory, not the possibly stale online projection.
LAAC defaults to bridge-backed ban writes and enabled administrative kick. The master `GAME_BRIDGE_ENABLED` flag
still defaults to false until the operator installs/enables the transport; it is independent of those feature defaults.

Run local migrations, then configure:

```dotenv
GAME_BRIDGE_ENABLED=true
GAME_BRIDGE_COMMAND_TTL_TIME=2m
GAME_BRIDGE_STALE_AFTER_TIME=15s
```

Rebuild/clear configuration caches as appropriate and restart the scheduler.
In admin **System Status → Features → Game bridge**,
a super-admin can use **Check bridge status** to check protocol/profile/heartbeat/capabilities without publishing.
Ordinary page rendering does not open a source connection.
The same explicit check reads the stored workload snapshot: verify that it becomes current after the first reporting
interval. Missing/stale metrics are not healthy zeroes; check `009`, grants and the deployed Lua set.
**Run round-trip test** sends a harmless `bridge.ping.v1` command and polls its result every two
seconds for up to 30 seconds. Success requires the running TFS Lua consumer to acknowledge the command; the test
does not change player/guild data. It checks round-trip transport, not guild-handler business privileges.
Missing `003_ping.sql`, missing `ping.lua`, an outdated entry script or missing EXECUTE privileges prevent the test.

**System → Game Bridge Operations** provides the local journal, including diagnostic attempts and late results.
A timeout is not proof that the source never handled the command. Automatic polling stops, but the normal reconciler
can still collect a late acknowledgement. For a manual pass:

```bash
bin/artisan game:bridge:reconcile
```

## Runtime behavior

`GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND=bridge` selects v2 without automatic fallback. Online admission, departure/removal,
rank assignments, leadership/succession/admin intervention and dissolution commit source SQL/evidence before native
refresh and final acknowledgement while players remain connected. The house extension can move a former leader
out of a transferred guild house if they lose access. See [runtime recovery and messages](../../../docs/guild-runtime.md).
Existing legacy commands keep their immutable v1 operation name and handler.

## Legacy v1 admission behavior and restrictions

Only portal invitations/applications are accepted by this first handler. Native TFS invitations remain read-only
in LAAC. The recipient accepts an invitation as the invited character; an officer accepting an application selects
an owned current leader/vice-leader. This is checked both in LAAC and in the source handler.

The target must be offline. Lua checks `Game.getPlayers()` GUIDs (avoiding ambiguous `Player(number)` resolution),
then makes one synchronous CALL on the game dispatcher. SQL additionally checks players_online, target ownership,
deletion flags, public player groups 1/2/3, level, account bans, premium, source guild creation identity, officer
ownership/role, base rank and capacity. Target/guild row locks serialize competing joins/capacity changes.

The stored local grant is immutable while processing: it represents the verified consent/approval at submission,
valid for its short TTL. Lua has no access to LAAC's user database. Portal-only changes after submission do not
retroactively revoke an already issued source command; source ownership, roles and bans are rechecked at execution.
Coordinate account unlinking/restores with outstanding operations. A permanent source rejection allows a new
explicit attempt; uncertain results must not be forcibly released from the UI.

On success, SQL adds rank-level-1 membership and removes the target's native invites in the same transaction as
the acknowledgement. The character loads source guild/rank/war state on its next login. This handler does not
mutate any already logged-in player's guild memory. This handler offers admission only; the separate member-change
handler below supports offline existing-rank assignments and departure/removal, not live changes or wars.

## Legacy v1 offline member changes

`004_guild_member_change.sql` plus `guild_member_change.lua` supply `guild.leave.v1`, `guild.kick.v1` and
`guild.rank.change.v1`. Their SQL, Lua files and grants are included in the full installation above.
When selecting legacy mode, verify all three capabilities alongside ping/join in System Status.
Missing/nontransactional `guild_wars` prevents handler advertisement; `players_online` can remain MEMORY.

The target must be offline; the authorizing officer may remain online. The handler protects the actual owner,
checks expected target rank/account and guild creation/owner, and blocks Leave/Kick during active wars. No rank
definitions, leadership, guild metadata, invitations or war records are mutated. No separate source table is added.
See [member management](../../../docs/guild-member-management.md) for the authority matrix, pending reservations,
failure/restore/ABA behavior and the cached member-count limitation visible to already-online players.

## Functional checks before production

For the default v2 path, complete [online-client acceptance](../../../docs/guild-runtime.md#functional-acceptance).
Then complete the [bridge workload and measurement checks](../../../docs/functional-testing.md#workload-protection-and-measurements):
verify burst limits, coalescing, progress of all command classes, current/stale samples and bounded debug logs.
Use the [monitoring guide](../../../docs/game-bridge-monitoring.md) to interpret results; unit tests do not establish
production capacity for a large online population.

The following checks describe the explicitly selected legacy v1 path, not runtime behavior.

Offline transfer, succession and dissolution additionally use `005_guild_lifecycle.sql` with `guild_lifecycle.lua`.
These files are included in the full installation above.
Transfer checks old/new leader offline; dissolution checks all members offline.
Both use one atomic CALL, source identity/role/ban checks and independent `players_online` verification.
Complete the [lifecycle functional checks](../../../docs/guild-leadership-and-deletion.md#functional-checks) too.

1. Verify heartbeat after restart and that missing/stale/mismatched profiles reject new commands.
   Click **Run round-trip test** and verify success, then stop the consumer after publishing a ping and verify timeout.
2. Accept an invitation with the target offline; verify one source membership, accepted request, public guild link
   and correct guild after logging in with the game client. Repeat for officer-approved applications.
3. Repeat while online, banned, already a member, without required premium, below level or with full capacity.
4. Change source owner/account/rank before execution; verify rejection and no partial membership.
5. Stop the consumer, submit, restart; test duplicate delivery and local synchronization failure after source success.
6. Test processing beyond TTL: do not manually reset it; allow the source to confirm expiry/rejection.
7. Inspect member counts and guild channels with other guild members online during offline admission.

Unit/integration tests do not substitute for this live-engine/client smoke test on your exact custom server.

### House rent and Market hold access

After the preceding house patches, apply native patches 006, 007, 008 and 009 in order.
Install the matching bridge adapters, including bootstrap.lua, engine.lua and house_auctions.lua.
The bridge delivers `house.premium.notice.v1` to the online owner or guild leader and, for guild houses,
to the guild channel. It checks current ownership and premium status before delivering each notice.
Guild house premium repossession uses `house.repossess.guild.premium.v1` and the matching
`009-guild-house-premium-review.diff`.
Enable the house auction Lua module for rent and repossession capabilities. Use houseRentPeriod = "never"
in the TFS configuration when LAAC collects rent. Rebuild and restart TFS before enabling LAAC's
HOUSES_RENT_ENABLED in read_write mode. Check the runtime in System Status.
The active Market hold set is loaded during startup and periodically refreshed by the bridge.

See the [house extension guide](../patches/house-auctions/README.md#native-extensions-for-rent-ownership-protection-and-listing-fees)
for the optional private listing fee patch and source checks. The current `house_auctions.lua` and `workload.lua`
also support the personal notice sent when a private resale is published.
