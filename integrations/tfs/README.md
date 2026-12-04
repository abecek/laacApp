# LAAC game integration bus — protocol 1

This is an optional, operator-installed **generic command bus**, not a guild-only queue. Its base transport
needs no TFS core patch or public HTTP endpoint. The profile for TFS 1.5 downgrade by Nekiro (8.60) supplies
versioned business handlers. Other profiles must supply their own source handlers; standard read-only syncs
remain independent of this bus.

For a plain-language explanation of the shared database queue, heartbeat, command expiry, crash/restart behavior
and timing configuration, read [how bridge communication works](../../docs/game-bridge-communication.md).

Optional [guild runtime core patches](patches/guild-runtime-refresh/README.md) expose
`Game.refreshGuild(guildId)` for TFS 1.4.2, TFS 1.6, and TFS 1.5 downgrade by Nekiro (8.60). The v2 guild
runtime handlers and the explicit diagnostic require this operator-installed extension. Legacy v1 handlers
retain their offline guards.

An explicit [guild runtime refresh diagnostic](../../docs/guild-runtime-refresh.md) can test the extension through
`guild.refresh.v1` without changing guild business workflows. Its Lua module is included in the complete installation
below; the diagnostic has no dedicated SQL routine.

## Features that require a working Game Bridge

For single-item shop parcels on TFS 1.5 downgrade by Nekiro (8.60), operators can instead install the
[standalone postal GlobalEvent](standalone-parcel/README.md). The shop row below describes the native backend.

These workflows rely on a fresh heartbeat and the matching capability from TFS. Install the complete SQL and Lua
set, database grants and GlobalEvent for the [supported TFS profile](nekiro-1.5-8.6/README.md). The table shows
what the feature needs beyond that common setup. Feature switches and runtime checks determine capability
availability. Some checks run when the handler executes a command.

| Feature | What needs a working bridge | Additional TFS prerequisites |
| --- | --- | --- |
| [Game account bans and character kicks](#account-bans-and-administrative-kick) | Applying, shortening or lifting a ban through the runtime backend, and kicking a character from the admin panel. | Account runtime routines and grants from the profile installation. |
| [Character moderation](../../docs/admin.md#character-operation-journal) | Teleport to temple, applying or releasing a game login hold, and completing a required character name change. | Enable the Lua teleport capability for temple teleports. Install the [native login restriction reader](patches/README.md#character-login-restriction-reader) for holds and required renames. |
| [Guild runtime](../../docs/guild-runtime.md) | Creating or renaming a guild, accepting admissions, departures and removals, rank changes, leadership transfers, admin interventions and dissolution. | The [native guild refresh extension](patches/guild-runtime-refresh/README.md) for runtime actions. The explicitly selected legacy offline path still uses the bridge's v1 handlers. |
| [Guild activity notices](../../docs/guild-activity-notifications.md) | Delivering in-game announcements for portal actions and completing the post-ban guild refresh workflow. | Guild notification Lua modules, the profile activity SQL and the native extension for guild refresh. |
| [Guild wars](../../docs/guild-wars.md) | Starting or ending wars in TFS and enforcing LAAC-managed scoring and outcomes. | Native guild refresh, war SQL and the [death hook](../../docs/guild-war-death-hook.md). |
| [House and guild house runtime](../../docs/houses.md) | Reserving or releasing bids, settling auctions and player resales, collecting or refunding listing fees, processing rent and repossession, and sending in-game listing and premium notices. | The [house patches and financial SQL](patches/house-auctions/README.md), including the extensions for the house features you enable. |
| [Item Shop delivery](../../docs/item-shop.md#delivery-and-recovery) | Buying and delivering items or bundles, granting Premium Time, and unlocking outfits, addons or mounts in the game. LAAC uses the TFS receipt to settle the order. | Native engine operations, shop delivery patches `011` and `012`, and `shop_delivery.lua`. Mounts also require a compatible engine and loaded mount definitions. |
| [Bridge diagnostics](#command-recovery) | Round-trip ping, heartbeat and workload reports, and the explicit guild refresh diagnostic. | Ping SQL and Lua for a round trip, metrics SQL and Lua for workload reports, and native guild refresh for the refresh diagnostic. |

A successful ping confirms basic transport. Before enabling a feature, use **Check bridge status** in System Status
to verify its advertised operation. A missing required script can prevent the TFS bootstrap from loading. A
missing native patch or a disabled feature can also leave a specific operation unavailable while the ping still works.

CMS content, Downloads and Gallery run inside LAAC. Standard read-only character, highscores, guild and house
catalogs use their own game database syncs and may show the last published projection during an outage.
[Stripe point purchases](../../docs/stripe-point-payments.md) use Stripe and the LAAC point ledger. Spending
those points on game rewards requires the Item Shop delivery capability.

## Components

Paths in this section are relative to `integrations/tfs/`, except for the explicitly named LAAC contexts.
The generic transport has no account or guild business rules; profile modules provide the engine-specific behavior.

### Shared transport, diagnostics and delivery

- `sql/001_bridge.sql`: generic durable commands, acknowledgements and consumer heartbeat tables in the game DB.
- `lua/bridge.lua`: bounded GlobalEvent dispatcher, capability registry and retry scheduling.
- `lua/workload.lua`: weighted command scheduling, soft time/work budgets and periodic numeric telemetry.
- `sql/009_bridge_metrics.sql`: stored workload snapshots and a completed-command index in the game DB.
- `sql/003_ping.sql` and `lua/ping.lua`: generic round-trip diagnostics; only bridge journal rows are modified.
- `lua/notifications.lua`: shared message rendering and personal/guild-channel delivery through the engine adapter.

### Profile composition and engine access

`nekiro-1.5-8.6/` contains the profile-specific SQL/Lua implementation and its installation guide:

- `lua/laac_bridge.lua`: minimal GlobalEvent entry point, delegating each tick to the bootstrap runtime.
- `lua/bootstrap.lua`: explicit module loader, dependency order and per-tick orchestration.
- `lua/bridge-settings.lua`: source scope, feature switches, workload limits and diagnostics settings.
- `lua/engine.lua`: wrappers around native engine, database, result, clock and message APIs; the adaptation point
  for engine-version differences.
- `lua/online.lua`: shared live online/offline observations used by guarded handlers.
- `lua/guild_messages.lua`: custom English message catalog, independent of portal i18n.
- `lua/guild_notifications.lua`: profile-owned recipient snapshots and durable notice claims for runtime guild changes.

### Business handlers and source evidence

Paths below are relative to `nekiro-1.5-8.6/`:

- `sql/002_guild_join.sql` and `lua/guild_join.lua`: offline v1 guild admission.
- `sql/004_guild_member_change.sql` and `lua/guild_member_change.lua`: offline v1 departure, removal and rank changes.
- `sql/005_guild_lifecycle.sql` and `lua/guild_lifecycle.lua`: offline v1 leadership, succession, intervention and
  dissolution.
- `sql/006_account_runtime.sql` and `lua/account_runtime.lua`: source-owned account ban changes and administrative
  character kicks, including execution evidence and runtime enforcement.
- `sql/007_guild_runtime.sql` and `lua/guild_runtime.lua`: v2 admission, membership and lifecycle transactions,
  durable execution/notification evidence, native guild refresh and final acknowledgement without disconnection.
- `lua/guild_refresh.lua`: explicit read-side diagnostic for native `Game.refreshGuild`; no dedicated SQL procedure.
- `lua/house_auctions.lua`: native reserve, increase, refund and settlement dispatch for primary auctions and
  player sales, with exact receipt validation and expired-command recovery. Players stay connected. Requires the
  [house extension and exclusive market handoff](patches/house-auctions/README.md).
- `lua/guild_activity.lua`: in-game announcements for portal guild settings, recruitment, lifecycle activity
  and guild house listing publication or cancellation.
- `sql/008_guild_activity.sql` and `lua/guild_ban_refresh.lua`: durable read-side retries for post-ban guild refresh;
  this table is not the portal activity outbox and retries never repeat a ban or membership mutation.
- `sql/010_guild_wars.sql`, `lua/guild_wars.lua` and `lua/war_notifications.lua`: source war rules, exact counters,
  immutable results, online enemy refresh and once-only notification attempts.
- `lua/war_death_hook.lua`: integration with the existing death script, not a parallel frag writer.
- [Guild core patches](patches/guild-runtime-refresh/README.md): native `Game.refreshGuild` extensions required by
  the v2 guild handlers and refresh diagnostic, separate from the generic bus.

### Optional native financial prerequisite

[Durable engine operations](patches/engine-operations/README.md) provide generic request/result dispatch and bank
escrow for TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6. The
[house guide](patches/house-auctions/README.md) covers the complete native patch and financial SQL sequence
required for the house capabilities in TFS 1.5 downgrade by Nekiro (8.60).

### LAAC publishing and confirmation

- `app/Application/GameBridge`: active-profile transport contracts, immutable local intents, capability/status and
  metrics reads, result-consumer registry and reconciliation. The TFS driver supplies the database transport adapter.
- `app/Application/GameGuild`: guild authorization, admission/member/lifecycle commands, activity outbox and local
  finalization after source confirmation.
- `app/Application/GameBan`: ban authorization, command publishing and finalization, including notification intents.
- `app/Application/GameCharacter`: administrative kick requests and their confirmed results.

The installation sections below list the complete SQL sequence, file destinations and required grants.

## Guild runtime refresh diagnostic

Compile/deploy the matching engine patch and complete the SQL/Lua installation below before testing the diagnostic.
The read-side diagnostic itself requires no SQL routine. Without native `Game.refreshGuild`, it logs
`runtime_api_missing` and does not advertise `guild.refresh.v1`; other handlers continue running.

In LAAC, a super administrator with guild view/manage permissions opens **Users -> Guilds -> View -> Refresh in TFS**
and explicitly starts the diagnostic in its modal. Check the returned command ID in Game Bridge Operations and
the TFS console. It refreshes engine memory, not SQL membership or LAAC projections.
See [the PoC acceptance procedure](../../docs/guild-runtime-refresh.md).

## Guild activity notifications

The full installation below includes `008_guild_activity.sql`, `guild_activity.lua` and `guild_ban_refresh.lua`.
The SQL installer creates `laac_bridge_ban_guild_refresh`.
The TFS engine account needs SELECT/INSERT/UPDATE/DELETE on that table and SELECT on guild/member/player source
tables. LAAC needs no additional game DB writes or EXECUTE grants. The `guild.activity.v1` handler uses the existing
command table and claims notice delivery before sending; its payload never contains executable Lua or SQL.

Check that `guild.activity.v1` is advertised. The handler requires no engine extension beyond `Game.refreshGuild`.
Missing `008` logs `missing_refresh_table` and prevents reliable automatic ban-related guild refresh, not bans.

The LAAC scheduler dispatches guild activity every ten seconds; the mail worker
is not involved. Manual pass: `bin/artisan game:guilds:dispatch-activity`.
See [events, delivery guarantees and functional checks](../../docs/guild-activity-notifications.md).

## Guild runtime installation

Build/deploy the matching [engine extension](patches/guild-runtime-refresh/README.md), complete the SQL/Lua
installation below and verify the diagnostic above. `007_guild_runtime.sql` creates `laac_bridge_guild_executions`,
`laac_bridge_guild_notifications`, and four procedures:
`laac_bridge_guild_join_v2`, `laac_bridge_guild_member_change_v2`, `laac_bridge_guild_lifecycle_v2` and the internal
`laac_bridge_guild_record_v2`. The full SQL set also includes the supported offline v1 handlers.

TFS credentials need EXECUTE on all four routines, SELECT/INSERT/UPDATE on both evidence tables, required
guild/member/rank/invitation DML and predicate SELECT grants, and command-result UPDATE. Tables used by business
transactions must be InnoDB. `players_online` is not used by v2 and may retain its normal MEMORY engine.
LAAC credentials need no new source DML or EXECUTE grant; they continue publishing/reading the queue only.

After installation, check the advertised `guild.join.v2`, `guild.leave.v2`, `guild.kick.v2`,
`guild.rank.change.v2`, `guild.leadership.v2`, `guild.dissolve.v2`, and optionally `guild.lifecycle.admin.v2`.
The last requires `allow_admin_guild_ops=true` in bridge settings.

In **System Settings → Guilds & Wars → Guilds**, set **Guild write backend** to **TFS Bridge** (the default).
For an environment value, use `GUILDS_WARS_ADVANCED_GUILD_WRITE_BACKEND=bridge` and refresh the configuration cache.
New runtime intents require the v2 capability. **Legacy / offline** (`legacy`) selects v1 for new requests.
Previously accepted intents keep their original protocol.
See [runtime rules and recovery](../../docs/guild-runtime.md) and complete its live-client checks.

All engine APIs, including DB/results, are wrapped in `engine.lua`. Customize that adapter for API differences.
`guild_messages.lua` contains custom English `[GUILD]:` messages; `notifications.lua` delivers one orange console
message per online recipient through `Bridge.notifyPlayer` / `Engine.sendSystemMessage`, plus one third-person
broadcast on that guild's open channel. Replay does not repeat either delivery; closed channels are not reopened.
No i18n is involved.

## Guild war runtime installation

War execution requires `010_guild_wars.sql`, `guild_wars.lua`, `war_notifications.lua`, native guild refresh and
the [death-script hook](../../docs/guild-war-death-hook.md). Replace only the existing war-frag insertion block;
copying the helper alone cannot provide correct scoring. Keep war writes disabled until installation and live
verification. See [rules, receipts and recovery](../../docs/guild-wars.md#bridge-contract-and-recovery).

## SQL installation for TFS 1.5 downgrade by Nekiro (8.60)

Take a game database backup first. On the TFS host, create `data/laac-bridge/sql/` inside the TFS root and copy
these installers there. Repository paths below are relative to the LAAC repository root:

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

Use an installation administrator with CREATE TABLE, CREATE ROUTINE and INDEX privileges. Install during maintenance:
`009` builds an index on the command journal, which can take time or wait for locks. Replace `GAME_DB_HOST`,
`INSTALLER` and `GAME_DB_NAME` below. Select the **TFS game database**, not LAAC's database, explicitly with `-D`;
otherwise the client reports `ERROR 1046: No database selected`. Use `-p` without an inline password so the client
prompts for it rather than saving the password in shell history.

### Run the full SQL sequence

Starting in the **TFS root directory**, run the installers in order:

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

`001` creates the generic queue/status tables; `002` installs `laac_bridge_guild_join_v1`; `003` installs
`laac_bridge_ping_v1`; `004` installs `laac_bridge_guild_member_change_v1` for Leave, Kick and rank changes;
`005` installs `laac_bridge_guild_lifecycle_v1` for leadership transfer/succession and dissolution. `006`
installs `laac_bridge_account_action_v1` and its execution evidence table for bans and administrative kicks. The
generic installers are shared. Installers `002`, `004`, `005`, and `006` target
TFS 1.5 downgrade by Nekiro (8.60). Other profiles need compatible handlers rather than blindly installing
these procedures. `007` is also profile-specific and installs the durable SQL-to-native guild runtime path
described above. `008` installs the independent read-side ban/guild refresh retry table; see activity
requirements above for grants. `009` creates `laac_bridge_metrics` and `bridge_completed_metrics`; it is generic
and idempotent. Grant TFS SELECT/INSERT/UPDATE on the metrics table and LAAC SELECT only. It does not replace
any existing procedure.

Procedure installers use MariaDB `CREATE OR REPLACE PROCEDURE`: rerunning them installs the shipped definitions
and preserves routine-specific grants. Tables use `CREATE TABLE IF NOT EXISTS`; the metrics index uses
`CREATE INDEX IF NOT EXISTS`. No installer truncates tables or clears execution/history evidence.
An existing table is not rebuilt or brought to a different schema by `IF NOT EXISTS`.
Run installers during maintenance with TFS and LAAC bridge producers/schedulers stopped: the full SQL sequence
is not one atomic operation, and a failure can leave a mixture of procedure versions. The installer account needs
CREATE ROUTINE and ALTER ROUTINE rights for replacement, in addition to the table/index installation privileges.
TFS does not execute these SQL files automatically; `artisan migrate` updates only LAAC's database.

The TFS database user needs EXECUTE on the installed procedures and their source DML privileges. For member
management this includes SELECT on predicate tables (including `guild_wars`), UPDATE/DELETE on `guild_membership`
and SELECT/UPDATE on `laac_bridge_commands`. Procedures use SQL SECURITY INVOKER, not elevated definer permissions.
Preserve normal gameplay grants; do not grant procedure execution or command-result writes to LAAC's runtime user.

Lifecycle handling additionally needs TFS EXECUTE on `laac_bridge_guild_lifecycle_v1`, SELECT on all required predicate
tables, UPDATE on `guilds`/`guild_membership`, and DELETE on `guilds`, `guild_ranks`, `guild_membership`, `guild_invites`.
Its required nine source/queue tables must be InnoDB; `players_online` can keep its normal MEMORY engine.

## Lua installation for TFS 1.5 downgrade by Nekiro (8.60)

Install the complete Lua set in the **TFS root**, using the destinations below:

| Repository file | TFS destination |
| --- | --- |
| `integrations/tfs/lua/bridge.lua` | `data/laac-bridge/bridge.lua` |
| `integrations/tfs/lua/ping.lua` | `data/laac-bridge/ping.lua` |
| `integrations/tfs/lua/notifications.lua` | `data/laac-bridge/notifications.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_wars.lua` | `data/laac-bridge/guild_wars.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/war_notifications.lua` | `data/laac-bridge/war_notifications.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/war_death_hook.lua` | `data/laac-bridge/war_death_hook.lua` |
| `integrations/tfs/lua/workload.lua` | `data/laac-bridge/workload.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/engine.lua` | `data/laac-bridge/engine.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_messages.lua` | `data/laac-bridge/guild_messages.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_notifications.lua` | `data/laac-bridge/guild_notifications.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_activity.lua` | `data/laac-bridge/guild_activity.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_ban_refresh.lua` | `data/laac-bridge/guild_ban_refresh.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_runtime.lua` | `data/laac-bridge/guild_runtime.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/online.lua` | `data/laac-bridge/online.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_join.lua` | `data/laac-bridge/guild_join.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_member_change.lua` | `data/laac-bridge/guild_member_change.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_lifecycle.lua` | `data/laac-bridge/guild_lifecycle.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_refresh.lua` | `data/laac-bridge/guild_refresh.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/guild_rename.lua` | `data/laac-bridge/guild_rename.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/account_runtime.lua` | `data/laac-bridge/account_runtime.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/character_teleport.lua` | `data/laac-bridge/character_teleport.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/login_restrictions.lua` | `data/laac-bridge/login_restrictions.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/house_auctions.lua` | `data/laac-bridge/house_auctions.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/bridge-settings.lua` | `data/laac-bridge/bridge-settings.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/bootstrap.lua` | `data/laac-bridge/bootstrap.lua` |
| `integrations/tfs/nekiro-1.5-8.6/lua/laac_bridge.lua` | `data/globalevents/scripts/laac_bridge.lua` |

Set `server` and `profile` in `bridge-settings.lua` to match LAAC. `online.lua` must load before all three guild handlers.
Register the entry script once in `data/globalevents/globalevents.xml`:

```xml
<globalevent name="LaacBridge" interval="2000" script="laac_bridge.lua" />
```

Review
`allow_admin_guild_ops=true`: this explicitly trusts authorized LAAC admins to choose an eligible ordinary member
as successor or schedule dissolution. Setting it false removes the selected protocol's `guild.lifecycle.admin`
capability; normal leader/system
operations remain available. Reload GlobalEvents/restart the server, then check capabilities in System Status:
`guild.leadership.v2`, `guild.dissolve.v2`, and optionally `guild.lifecycle.admin.v2` for default runtime mode.
Run LAAC migrations and `bin/artisan db:seed --class=AdminPermissionSeeder`; keep its scheduler running.
No source SQL installer runs automatically from LAAC. Functional/recovery rules are in
[leadership and dissolution](../../docs/guild-leadership-and-deletion.md).

`data/globalevents/scripts/laac_bridge.lua` loads only `data/laac-bridge/bootstrap.lua` and delegates `onThink` to its
runtime. The bootstrap loads settings, dispatcher and the explicit module list in dependency order, then runs the
dispatcher and optional ban enforcement on each tick. It never discovers/executes arbitrary files from the directory
or command payloads. Module-list changes belong in the bootstrap, not the GlobalEvent adapter.

## Account bans and administrative kick

The full SQL/Lua installation includes the account runtime handlers. Verify these shipped defaults in
**TFS** `data/laac-bridge/bridge-settings.lua`:

```lua
allow_ban_management = true,
allow_character_kick = true,
enforce_external_bans = false,
external_ban_batch = 10,
```

These are fields inside the existing returned settings table, not a separate Lua script or LAAC `.env` options.
Explicit ban/kick handlers default to enabled. The external-ban safety scan defaults to disabled: it disconnects
sessions left online after a ban written by SQL/another writer without a kick, including reconnect paths.
Enabling it performs synchronous per-character SQL in TFS Lua and can load the game DB or stall the engine.
The batch defaults to 10 (clamped 1–100 online sessions checked per tick). It does not create another ban writer
or require a login script. LAAC's independent DB ban sync and explicit bridge ban/kick commands remain enabled.
Install the required SQL before loading the consumer. Missing/incompatible handlers are not advertised even when
their flag is true.

The engine credentials need EXECUTE on `GAME_DB_NAME.laac_bridge_account_action_v1`, SELECT on `accounts`, `players`,
`account_bans` and commands, INSERT/UPDATE/DELETE on `account_bans`, INSERT on `account_ban_history`,
SELECT/INSERT/UPDATE on `laac_bridge_account_executions`, and UPDATE on command results. Preserve normal gameplay
grants. All six procedure-owned tables must be InnoDB; these handlers do not depend on `players_online`.
The procedure uses `SQL SECURITY INVOKER`. LAAC publishes/reads commands with its existing bridge grants and still
reads source bans/identities; **bridge mode does not need PHP ban-table DML or procedure execution privileges**.

Reload GlobalEvents/restart TFS. In LAAC, run app migrations and refresh `AdminPermissionSeeder`, then configure:

```dotenv
GAME_BRIDGE_ENABLED=true
GAME_ACCOUNT_BANS_WRITE_MODE=bridge
GAME_ACCOUNTS_CHARACTERS_BANS_MODE=read_write
GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID=YOUR_EXISTING_TFS_STAFF_CHARACTER_ID
GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED=true
GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_TTL_TIME=30s
GAME_ACCOUNTS_CHARACTERS_ADVANCED_CHARACTER_KICK_REQUESTS_PER_MINUTE=10
```

The moderator value is a numeric **TFS player ID**, not the text placeholder above. Clear/rebuild configuration caches
and restart long-running scheduler processes. **Check bridge status** must advertise all three `account.ban.*.v1`
operations and `character.kick.v1`; ping success alone is insufficient. Keep Laravel Scheduler running for receipt
publication. Queue workers are needed only for existing notification delivery, not for the source command bus.
See [ban/runtime behavior and recovery](../../docs/bans.md#runtime-enforcement-and-administrative-kick).

`GAME_ACCOUNT_BANS_WRITE_MODE=bridge` and `GAME_ACCOUNTS_CHARACTERS_MODERATION_CHARACTER_KICK_ENABLED=true`
are the LAAC runtime feature defaults.
The separate master transport switch, `GAME_BRIDGE_ENABLED`, still defaults to false until the operator installs
the bridge and enables it. Existing `.env` and deployed Lua settings are not rewritten when templates are updated.

`GAME_ACCOUNT_BANS_WRITE_MODE=direct` explicitly selects the legacy SQL writer. There is no automatic fallback
from bridge to direct. Do not change modes while a ban intent/engine command is unresolved: stop new requests,
drain/reconcile both journals and inspect current source bans first. Disabling LAAC publishing does not retract
commands already delivered to TFS, nor disable source-side external enforcement. Disable the relevant Lua settings
and reload the consumer when suspending execution; retain all execution evidence and existing ban/history rows.

## Protocol and trust boundary

A command has an opaque ULID, protocol version, operation version, server/profile identity, serialized JSON payload,
SHA-256 integrity fingerprint, creation/expiry times and durable result. `prepared` is local; game states are
`queued`, `applied` and `rejected`. Local `unknown` means the outcome must be reconciled, not that the write failed.
`applied` with no `finalized_at` means the game committed but local application/projection work is unfinished.

Only trusted LAAC runtime credentials can publish commands. The consumer uses static registered handlers; a payload
can never supply SQL, Lua, a procedure name or a filesystem path. Hashes detect inconsistent retries, **not malicious
database administrators**. Protect DB credentials, restrict network access and use least privilege. There is no
shared web token, HTTP listener or access to LAAC's application DB from TFS.
Do not put passwords, credentials, tokens or other secrets in command payloads or results: both journals are durable.

The profile provider resolves the existing runtime game connection. Retries reuse the exact ID and serialized bytes;
duplicate IDs with different metadata are rejected. Source results are checked against the local fingerprint and
scope. A fresh compatible heartbeat/capability is required before accepting a new local intent.

## Why stored procedures

The database wrapper in TFS 1.5 downgrade by Nekiro (8.60) automatically reconnects and retries SQL. Splitting a
transaction over Lua `db.query` calls could continue after a lost transaction. The dispatcher uses an
**idempotent CALL for each source mutation**. The handler owns START TRANSACTION, validation, mutation, result
and COMMIT. An SQL error rolls back and leaves the command queued. A reconnect/retry after a successful commit
reads the existing final result and makes no new write. Attempt counters are diagnostic only and are updated
outside the business transaction.

Account runtime actions additionally perform engine effects after that transaction. `006` commits the ban together
with a command-linked execution row and `ban_committed=1` progress. The command remains `queued` while runtime
enforcement is pending. Session capture and final acknowledgement are separate idempotent statements, never a
transaction split across Lua calls. The progress consumer can restrict the portal before engine enforcement finishes;
the full ban sync shares its publication lock and never infers this command's success from a coincidentally equal ban.

Do not use `db.asyncQuery`, `addEvent`, yielding or separate BEGIN/COMMIT calls to implement a command transaction.
Every new handler needs equivalent atomicity/idempotency tests. Repeated failures rotate by last attempt so they do
not starve newer supported commands. Unknown operations are excluded and retained for a compatible consumer.
Procedures must not emit result sets: use `SELECT ... INTO` internally and persist acknowledgements in
`result_json`. The engine DB wrapper is not a general multi-result procedure client.

## Extending the bus

1. Define a new versioned name and bounded payload schema, e.g. `some.operation.v1`.
2. Register an Application result consumer at the provider composition root.
3. Implement source validation/mutation/result in a profile-owned idempotent SQL procedure.
4. Register a Lua handler that verifies required live engine predicates and makes one CALL; include its initializer
   in the profile bootstrap's explicit module list in dependency order.
5. Advertise only installed supported handlers; test source errors, replay and local refresh failure.

Do not silently change an existing operation's meaning or protocol schema. Upgrade compatible consumers before
publishers. Never drop/replace a running procedure with commands in flight; disable publishing and drain/reconcile
the queue first. Offline Leave/Kick and member/vice-leader rank assignments use the profile's member-change handler.
Leadership/succession/dissolution use separate versioned handlers. Runtime v2 records SQL execution evidence before
native refresh and final acknowledgement. Rank-definition edits and war writes are **not implemented**.

## Operation and recovery

### Workload settings and monitoring

In TFS `bridge-settings.lua`, the defaults are `batch=10`, `tick_budget_ms=25` and `notification_batch=2`.
The current bootstrap loads `workload.lua`, which shares a soft time budget across dispatch and maintenance.
An active handler/SQL call cannot be interrupted. Security, other business commands and notifications receive
weighted service; these limits do not replace LAAC's per-account/per-guild burst protection.

Stored metrics publish at `metrics_interval_seconds` (default 60). `diagnostics.enabled=true` adds bounded console
summaries; it does not enable/disable metric publication. `diagnostics.interval_seconds` controls console cadence,
while `slow_command_ms` and `slow_tick_ms` control console thresholds. In System Status, **Check bridge status** reads the latest
stored sample; page rendering does not query TFS. Missing/stale samples must not be interpreted as healthy zeroes.
See [configuration and guarantees](../../docs/game-bridge-hardening.md) and
[how to interpret high values, warnings and logs](../../docs/game-bridge-monitoring.md).
**Metrics history** reads LAAC's retained samples only. Its collector uses the configured database transport to SELECT
one source row per scheduled pass, without adding Lua work; see
[history configuration](../../docs/game-bridge-monitoring.md#history-and-charts).

### Command recovery

`game:bridge:reconcile` handles at most 100 unfinished local operations per run, oldest checked first. Scheduler runs
it every ten seconds when enabled; Lua polls every two seconds by default. Public lists poll every ten seconds.
No queue worker is required for this flow; a continuously running Laravel scheduler is required for recovery.
System Status exposes a super-admin-only **Run round-trip test** button. It publishes `bridge.ping.v1` and polls for a
`pong` acknowledgement for up to 30 seconds without touching game business tables. The test also works without a
scheduler while the page remains open; the scheduler handles recovery after leaving it. A heartbeat-only probe does
not prove round-trip delivery. A successful ping does not certify installation/permissions of other handlers.
Setting `GAME_BRIDGE_ENABLED=false` stops LAAC delivery/reconciliation; it does not retract commands already queued
in the game database. Stop/reload the TFS consumer as well when suspending source execution for maintenance.

Timeout does not release a recruitment reservation. Missing/invalid acknowledgements, mismatched identities or
missing result handlers require reconciliation/operator investigation. Never delete local intents or source results
to "retry" an uncertain operation. No automatic command/result pruning is shipped: retain both sides' history.

Once TFS confirms admission, projection failure retries **only local refresh**. After confirmed source rejection,
the request returns to pending (or expires), displays a safe reason and may be tried again with a new command.
Cancellation/rejection/expiration cannot modify a processing request. An unavailable bridge does not disable syncs.

Keep both clocks synchronized. Only one live TFS process may consume a given server/profile. After a database
rollback/restore, stop publishing/consuming, inspect both journals and resolve uncertain/restored commands before
re-enabling. A restored DB can also restore old queue states; application success must not be used to recreate
missing source membership blindly. Short TTLs reduce exposure but are not a replacement for restore coordination.

The synchronous TFS DB wrapper can block the game dispatcher during a database outage/reconnect loop. This is an
existing engine limitation; the bus does not promise non-blocking operation or add an unbounded batch. Monitor DB
latency and use a small batch; a non-blocking transport would require a separate engine design.

## Source error logging

Bootstrap emits `[bridge][LAAC bridge][INFO] Loaded: <path>` after each file and its initializer load successfully,
followed by `Bootstrap ready: data/laac-bridge/bootstrap.lua`. These messages appear during script loading/reload,
not on every tick. Only fixed file paths are printed, never settings contents. For example:

```text
[bridge][LAAC bridge][INFO] Loaded: data/laac-bridge/bridge-settings.lua
[bridge][LAAC bridge][INFO] Loaded: data/laac-bridge/bridge.lua
[bridge][LAAC bridge][INFO] Loaded: data/laac-bridge/guild_join.lua
[bridge][LAAC bridge][INFO] Bootstrap ready: data/laac-bridge/bootstrap.lua
```

A loaded file does not prove its feature is enabled or its SQL handler is available: inspect advertised capabilities
in System Status. Required file/initializer failures stop initialization without logging that file as loaded or
announcing bootstrap readiness; native Lua loader diagnostics retain the offending file/line.

Lua emits single-line errors to TFS standard output, prefixed with the durable command ULID when one is known:

```text
[01M71F1A91SENANTCZ2BSMZCMQ][LAAC bridge][ERROR] operation=guild.join.v1 code=sql_call_unconfirmed
```

Use that exact ID to find the row in **Game Bridge Operations** and `laac_bridge_commands`. Codes distinguish
`handler_exception`, `sql_call_unconfirmed`, `payload_read_unavailable` and `attempt_write_unconfirmed`.
Errors without a command use `[bridge]` instead (startup/schema checks, heartbeat, transaction probe or dispatcher).
Raw exception messages, payloads and credentials are not printed by these bridge log helpers. Business rejections
such as `character_online` remain durable result codes, not Lua failures. No success log is emitted on each poll.

There is no extra Lua log file: configure the TFS service manager/stdout redirection to retain console output.
The engine's native SQL/script loader errors may still use its own format; Lua cannot change those prefixes.
A false queue read also means an empty queue in the engine API, so it is not treated as an error on every tick.
Handler exceptions are isolated per command; an unexpected dispatcher exception is caught at the GlobalEvent boundary
and the next tick can retry. Errors while initially loading a missing Lua/settings file still use TFS's loader log.
Deploy matching dispatcher, entry script, shared helpers and profile handlers together, then reload GlobalEvents.
Install `guild_member_change.lua` with `004_guild_member_change.sql` for offline member changes; never advertise an
operation before installing its atomic source handler. Use the SQL installation commands above;
[member management](../../docs/guild-member-management.md) describes application behavior and recovery, not installation.

## Tests

```bash
docker compose exec -e LAAC_TEST_MARIADB_BRIDGE=1 php-fpm php artisan test tests/Feature/GameBridgeMariaDbTest.php
bin/artisan test tests/Feature/GuildAdmissionBridgeTest.php
lua5.1 tests/Integration/TfsBridge/consumer.test.lua
lua5.1 tests/Integration/TfsBridge/bootstrap.test.lua
lua5.1 tests/Integration/TfsBridge/lifecycle.test.lua
lua5.1 tests/Integration/TfsBridge/account-runtime.test.lua
lua5.1 tests/Integration/TfsBridge/guild-runtime.test.lua
lua5.1 tests/Integration/TfsBridge/notifications.test.lua
lua5.1 tests/Integration/TfsBridge/workload.test.lua
docker compose exec -e LAAC_TEST_MARIADB_GUILDS=1 php-fpm php artisan test tests/Feature/GuildActivitySqlMariaDbTest.php
bin/artisan test tests/Feature/GameBanRuntimeBridgeTest.php tests/Feature/Admin/CharacterKickTest.php
docker compose exec -e LAAC_TEST_MARIADB_BRIDGE=1 php-fpm php artisan test tests/Feature/AccountRuntimeMariaDbTest.php
docker compose exec -e LAAC_TEST_MARIADB_BRIDGE=1 php-fpm php artisan test tests/Feature/GuildLifecycleMariaDbTest.php
```

The MariaDB test creates/drops only its own randomly named disposable database. It never installs anything into the
operator's app/game databases. Override test access with `LAAC_BRIDGE_TEST_HOST`, `LAAC_BRIDGE_TEST_USER` and
`LAAC_BRIDGE_TEST_PASSWORD`. Lua tests mock the engine API; complete the profile's live-server functional checks
before production enablement.
