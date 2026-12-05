# TFS 1.4.2, 1.6 and 0.4 rev. 3777

Choose the exact profile with `GAME_DRIVER=tfs` and `GAME_DRIVER_PROFILE`. Supply a SELECT connection for world
snapshots. Copy the running datapack's `data/XML/vocations.xml` to
`storage/app/private/game-drivers/tfs/<profile>/vocations.xml` in LAAC. Configure runtime SQL credentials
for writes and the bridge. On 0.4 set `TFS_LEGACY_WORLD_ID` to the numeric `worldId` in TFS (default 0).
Set `TFS_LEGACY_GUILD_HALLS` to match `guildHalls` in the same game configuration.
The account writer requires a compatible SHA-1 game credential configuration on 0.4.
The 3777 exclusive house market has been exercised on a local game server. Other entries are **implemented, not tested** on running engines.

| Profile | Stock readers | Optional bridge |
| --- | --- | --- |
| `tfs-1.4.2`, `tfs-1.6` | Characters, highscores, online, deaths, guilds, wars, houses | Modern guild, moderation, house and shop handlers using the matching 001â€“012 native series |
| `tfs-0.4` | World-scoped characters, highscores, online, deaths, guilds, wars and houses | Heartbeat, metrics, kick, temple teleport, account bans, login restrictions, guild management, wars, house auctions, player sales, rent and Item Shop delivery |

## Prepare the files

Run the following from the LAAC checkout with Python 3, replacing the profile as appropriate.
Use a new destination directory. The command stages files for inspection.

```bash
python3 integrations/tfs/prepare-profile.py tfs-1.4.2 ./tfs-bridge-overlay
```

With TFS and bridge producers stopped, copy the **contents** of the overlay's `data/` to the matching TFS
datapack's `data/`. On an upgrade, preserve existing Lua settings and merge new defaults. Edit `data/laac-bridge/bridge-settings.lua`. Match `server` to the LAAC server key,
keep the chosen `profile`, and match the 0.4 `world_id` to TFS and LAAC. Each game process needs a unique server key.
Modern profile SQL uses the stock `players.deletion` column. Install the SQL **from the generated directory**.
Use MariaDB 10.6+ and InnoDB for transactional tables.

## Install the database and GlobalEvent

Follow the [Game Bridge SQL installation sequence](README.md#run-the-full-sql-sequence) for the selected profile.
After all required imports succeed, register the consumer.

Register one event in `data/globalevents/globalevents.xml`. For 1.4.2 and 1.6 use:

```xml
<globalevent name="LaacBridge" interval="2000" script="laac_bridge.lua" />
```

For 0.4 use its legacy XML attributes:

```xml
<globalevent name="LaacBridge" interval="2000" event="script" value="laac_bridge.lua" />
```

## Engine-specific actions

**1.4.2 and 1.6.** Apply patches 001â€“012 from the [1.4.2](patches/forgottenserver-1.4.2) or
[1.6](patches/forgottenserver-1.6) series in order to the matching clean sources and rebuild TFS.
For native bank and house operations, complete step 2 of the [SQL installation sequence](README.md#run-the-full-sql-sequence).
Follow the [runtime grants, hook installation and checks](nekiro-1.5-8.6/README.md) using the prepared files.
For guild wars, keep the ordinary character death insert. Replace only the stock war-kill writer with the
[LAAC death hook](../../docs/guild-war-death-hook.md) in `data/creaturescripts/scripts/playerdeath.lua` on 1.4.2 or `player_death.lua` in that directory on 1.6.
Configure native rent and market authority as described in the [house guide](patches/house-auctions/README.md).
Item Shop native parcels go to the configured town depot. The separate 8.60 standalone locker plugin has a different storage contract.

**0.4 rev. 3777.** Install the overlay SQL before starting a patched server. Apply the
[0.4 patches](patches/tfs-0.4-3777/) in numerical order and rebuild. The login guard checks its world-scoped
restriction table on login and reconnect. If that lookup fails it denies login. Ping, workload metrics and
temple teleport use stock Lua. Leave `allowClones=false` for session-bound operations.

- **Characters.** Creation and deletion use the game runtime SQL connection. Keep the stock skill creation trigger.
  Verify starter towns against the map. Database samples must belong to the configured world. Before enabling
  deletion, check any custom cleanup jobs against the LAAC grace period. The stock deletion trigger releases
  houses by owner ID across worlds. LAAC checks that dependency before marking or purging a character.
- **Guilds.** The **Legacy / offline** backend supports offline founding and member changes. For online founding,
  joins, rank changes, transfer, dissolution, rename and notifications, select the **runtime** backend, apply
  patch 003 and set `ingameGuildManagement=false`. Otherwise the engine can overwrite SQL ranks during a player
  save. Set the minimum character age to zero on the stock schema. Match `TFS_LEGACY_GUILD_HALLS` to the engine.
  For guild halls install SQL 009 and grant SELECT on its journal to the LAAC reader. Both guild backends record
  which halls changed representative during a leadership transfer. LAAC refreshes those halls when it processes
  the receipt. The guild keeps ownership and the new leader receives access through the stock rank rules.
  Dissolving a guild closes its LAAC-managed wars and preserves the final results. Resolve active native wars and release guild-owned halls before dissolution.
- **Wars.** Install patch 004 with `010_guild_wars.sql`. The stock death logger produces `guild_kills` linked
  to `player_deaths.id`. For managed wars the trigger records a frag once and closes the war at the configured
  limit. The consumer reconciles deadlines, receipts, live emblems and notices. Keep native death logging enabled.
- **Moderation.** Native penalties share the `bans` table. Account bans affect all worlds sharing that account.
  The supplied view reads type 3 penalties. The history trigger records subsequent deactivations by either TFS
  or LAAC. The read connection needs SELECT on the view, source tables and history. Give the runtime writer
  SELECT/INSERT/UPDATE on `bans` for direct moderation. The bridge consumer needs EXECUTE on its installed
  procedures and the underlying privileges for each enabled operation (`SQL SECURITY INVOKER`), including the
  guild execution/notice journal, restrictions and war tables. Use an installer account for DDL and triggers.
- **Houses.** For the read-only catalog install `009_house_ownership.sql` to include ownership revisions.
  For `read_write` also install [014_house_market.sql](tfs-0.4/sql/014_house_market.sql), apply the native series through
  [010-house-depot-save.diff](patches/tfs-0.4-3777/010-house-depot-save.diff) and rebuild TFS. Grant the LAAC reader
  SELECT on the ownership journal, purchase records and operation journal. The game process needs EXECUTE on both
  market procedures and access to their source tables, including DELETE on `laac_legacy_house_operations` for
  revalidating unclaimed preparations. On upgrade, reapply SQL 014 and refresh `house_market.lua` with TFS stopped.
  After a restart the bridge can replace an unused ticket. An unfinished operation with a native run token
  requires operator verification before any retry. Finish any stock auctions before switching authority.
  In TFS set `laacHouseMarket=true`, enable `bankSystem` and keep clones disabled. In the installed
  `data/laac-bridge/bridge-settings.lua` set both `allow_house_auctions` and `house_market_exclusive` to true.
  Restart TFS, check **System Status â†’ Features â†’ Houses**, then enable LAAC house writes. Configure LAAC rent
  separately if you want to collect it. The exclusive patch suppresses stock rent, native sales and auction settlement.
  Settle open bids and listing fees before switching back. See [3777 settlement and recovery](../../docs/houses.md#tfs-04-rev-3777).
- **Item Shop.** The [standalone parcel plugin](standalone-parcel/README.md) delivers single-item offers to a
  town depot on an unpatched 0.4 process. For bridge delivery, install SQL 011â€“013 and native patches 005â€“007.
  The consumer advertises each installed product type with `allow_shop_delivery=true`. Account premium extends
  `premdays/lastday`. Keep the delivery receipt tables across restarts. Outfit and addon purchases are granted to
  the selected character using its sex and the engine's outfit definitions. A full player save folds pending grants
  into stock reserved storage. Native premium wear restrictions still apply. Install the outfit grant table before
  starting a binary with patch 006 since the player loader reads it. Stock 3777 has no mount system.
  Parcel delivery checks depot capacity, supports quantities and packs bundles inside their configured container.
  If TFS stops after claiming mail, the consumer checks each stamped parcel in the selected depot. Missing proof
  puts the order under review and keeps the points reserved. Never resend a partially delivered order.

Start TFS, enable Game Bridge in LAAC and run its System Status ping. Verify the heartbeat profile, age and exact
advertised operations before enabling workflows. On stock 1.x keep the engineâ€™s clone mode off when using the online list, because TFS skips its online table updates in clone mode. Start the LAAC scheduler and queue worker for reconciliation.
