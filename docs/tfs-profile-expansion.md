# TFS profile expansion

Milestone 10.2.11 ships readers for public character profiles, highscores, the online list and death history on stock TFS 1.4.2, 1.6 and 0.4 rev. 3777. LAAC reads these datasets through the SELECT-only game connection. The optional fourth target is the specific TFS 1.8 downgrade for 8.60 maintained by Mateuzkl. Runtime writes, standalone parcels and Game Bridge operations have separate acceptance criteria below.

## What was compared

The [SQL inventory](tfs-profile-schema-deltas.md) compares feature tables against the **clean engine schema** for TFS 1.5 downgrade by Nekiro (8.60). The operator dump is a second baseline for regression tests. The identifiers below are the first 16 hexadecimal characters of SHA-256 over the files as supplied. Source references in this document are relative to the named engine tree.

| Input | Base tables in supplied DDL | Seeded db_version | SQL fingerprint | src/iologindata.cpp fingerprint |
| --- | ---: | ---: | --- | --- |
| TFS 1.5 downgrade by Nekiro (8.60), source schema | 30 | 29 | `cda08c6c0a8160ac` | `c33a335f439d3dfd` |
| Same engine, extended database dump | 35 | — | `45f4851ebda6f108` | Same reference engine, local extensions require separate verification |
| TFS 1.4.2 | 29 | 29 | `828d49fed7ee71d5` | `b9d5bbe93415b5c4` |
| TFS 1.6 | 32 | 37 | `702cdad0b3131a08` | `25787906160ee1b2` |
| TFS 0.4 rev. 3777, MySQL | 31 | 25 | `270e8bfd6a540139` | `1e7583df4edf5fed` |
| TFS 1.8 downgrade (8.60), supplied fork | 63 | 63 | `f154db7c8675ab06` | `3d9fcc05a31745a4` |

The separately supplied SQL files for 0.4, 1.4.2 and 1.6 match their engine trees byte for byte (`schemas/mysql.sql` on 0.4, `schema.sql` on 1.x). For 1.8 the checkout itself supplies SQL, migrations, C++, Lua, vocation/group XML and a map. Its base schema seeds version 63 while `data/migrations/69.lua` advances the database to 70. Capture the effective schema after an isolated engine boot. A matching version number alone would also confuse the two distinct version-29 schemas.

## Engine findings that change the implementation

| Area | TFS 1.5 downgrade by Nekiro (8.60) | TFS 1.4.2 and 1.6 | TFS 0.4 rev. 3777 | Optional 1.8 fork |
| --- | --- | --- | --- | --- |
| Accounts and login | Account name, SHA-1 hex in SQL, `accounts.type`, `premium_ends_at` | 1.4.2 checks the account name and SHA-1. 1.6 HTTP login uses email, reads `UNHEX(password)` and creates a session. Its protocol login also accepts name or email. | `accounts.group_id`, `premdays`, `lastday`. The engine ages days and handles 65535 specially. The supplied config defaults to `encryptionType = "plain"`; LAAC currently writes SHA-1 hex. A successful insert does not prove a usable login. | Login resolves a unique identifier, reads `UNHEX(password)` and also selects `tibia_coins`. Its native currency and LAAC's shop balance are separate. |
| Character visibility and vocation | Engine ships `deletion`. The dump also has `deleted` and `hide_char`. The public profile uses only the [upstream `deletion` column](https://github.com/nekiro/TFS-1.5-Downgrades/blob/8.60/schema.sql). | Both stock schemas have only `deletion` of those three. Stock group XML uses access 0 for groups 1–3. Read each installation's vocations and promotions. | `players.deleted`, `world_id`, character and account groups. Group 2 already has access 1 in the supplied XML. Stored vocation and promotion level are separate. Scope to one configured world before paging. | Stock `deletion`, custom vocations and native character auctions. Login excludes certain auctioned characters. Separate public visibility from eligibility to manage or receive items. |
| Highscores | Seven skill/tries pairs in `players`, magic level and mana spent separately | Same source columns. Test high unsigned experience and ties. | Seven `player_skills` rows keyed by player and skill ID. Magic stays on `players`. Page characters first and fetch their skills in one bounded batch. | Same core skill columns plus custom progression such as `reset`. Only publish mapped categories. |
| Online membership | `players_online(player_id)`, MEMORY, primary key. Engine skips maintenance with clones enabled. | Same membership contract and clone guard. Take one bounded snapshot per sweep. | `players.online` becomes a counter with clones. Select `online > 0` once per character in the configured world. | MEMORY table includes cast data and a password, with no unique player key in the supplied DDL. Select distinct player IDs only. The engine has separate update and removal paths. |
| Deaths and war kills | Death Lua records last hit and most damage in one row. No death primary key. War kills in `guildwar_kills`. | Common death projection and war layout. Preserve legitimate identical deaths in global and per-victim windows. | C++ writes one death plus killer rows. Pick `killers.final_hit` before ranking. A summon can produce both player and environment records for the **same kill ID**. War frags reference the death through `guild_kills`. | Same basic death projection. The war script writes `guild_war_kills(war_id,killer_guild,killer,victim,time)`; no stored target-guild column. A current guild membership is insufficient historical evidence. |
| Guilds, houses and bans | Membership table, houses with `town_id`, separate ban and ban-history tables. Rich ownership history uses optional engine tables. | Similar stock read paths. Distinguish stock house catalog from patched journals, auctions and game actions. 1.6 also stores player IP as `varbinary(16)`. | Membership via `players.rank_id → guild_ranks.guild_id` and `guildnick`. Wars use `guild_id/enemy_id`. Houses keyed by ID **and world**, town in `houses.town`, separate auctions, no SQL towns catalog. `bans` mixes account bans, IP bans and other types with active/expiry flags. | `houses.type` changes the meaning of owner ID for guildhalls. Respect protection, guild ownership and native auctions before considering any write. |
| Character creation and inventory | Profile-owned templates and starter items. The postal service routes to the addressed town's depot locker and the standalone plugin verifies its saved parcel there. | 1.4.2 and 1.6 stock mail delivers to the inbox, including the offline temporary-player path. Neither ships `player_depotlockeritems`. 1.6 loads and rewrites outfit and mount entitlement tables during player saves. | `players.conditions` is a non-null BLOB. An insert trigger creates skills 0–6 at level 10. Legacy mailbox passes the depot ID to `playerMail`. Verify its Lua API and saved item tree separately. | Mail can target a town-specific inbox. A pending player-save journal can be replayed after restart. Character auctions can change ownership. Ordinary SQL insert success is insufficient proof of delivery. |

### Source anchors for verification

| Tree | Files and symbols to inspect when implementing |
| --- | --- |
| TFS 1.5 downgrade by Nekiro (8.60) | `src/iologindata.cpp` (`updateOnlineStatus`, load/save of `player_depotlockeritems`), `src/mailbox.cpp` (online locker at line 106, offline load at 116), `data/creaturescripts/scripts/playerdeath.lua`, `src/ioguild.cpp`, `src/iomapserialize.cpp`, `data/XML/groups.xml` and `vocations.xml` under the same directory. |
| TFS 1.4.2 | `src/iologindata.cpp` (password comparison at 69, online maintenance at 160, depot loading around 460), `src/mailbox.cpp` (inbox at 89), `src/iomapserialize.cpp` (house updates at 302), `data/creaturescripts/scripts/playerdeath.lua`, group/vocation XML. |
| TFS 1.6 | `src/http/login.cpp:54`, `src/protocollogin.cpp:71`, `src/http/tests/test_login.cpp` (engine-side fixtures), `src/iologindata.cpp:73` (membership), 522 and 867 (cosmetic load/save), `src/mailbox.cpp:85`, `data/creaturescripts/scripts/player_death.lua:47`. |
| TFS 0.4 rev. 3777 | `config.lua.dist` (world, encryption, death list), `src/protocollogin.cpp:145`, `src/tools.cpp:133`, `src/iologindata.cpp` (premium at 328, promotion at 465 and 885, skills at 606, transactional deaths at 1099, online counter at 1699), `src/ioguild.cpp:148`, `src/iomapserialize.cpp:192`, `src/ioban.cpp:82`, `src/mailbox.cpp:68`, `schemas/mysql.sql` (triggers). |
| TFS 1.8 downgrade (8.60) | `src/iologindata.cpp:144` (authentication and auction exclusions), 321 (online), `src/player.cpp:3192` (removal), `src/mailbox.cpp:54`, `src/house.cpp` (`House::setOwner`), `src/save_manager.cpp:644` (replay), `data/scripts/creaturescripts/others/playerdeath.lua:56` (war kill), `data/migrations/63.lua` through `69.lua`. |

## Implementation and follow-up scope

The [driver registry](../packages/laac/tfs-game-driver/src/TfsGameDriverServiceProvider.php) registers all four
profile keys. The [modern factory](../packages/laac/tfs-game-driver/src/Profiles/Modern/ModernTfsProfileFactory.php)
shares the 1.x readers and uses the upstream character schema. The [legacy profile](../packages/laac/tfs-game-driver/src/Profiles/Legacy)
reads each dataset within the selected 0.4 world. The [installer and operation matrix](../integrations/tfs/stock-profiles.md)
list the available bridge actions. Standalone parcel delivery has separate scripts for the 8.60 depot locker and the 0.4 serialized depot.
The optional 1.8 fork still needs its own driver and effective post-migration schema. See the table above for the
auction ownership, death attribution and save journal differences.

### Feature parity for 10.2.11

The reference is the public TFS 1.5 downgrade by Nekiro (8.60) profile. For every other shipped profile, compare
the player and admin workflows, the driver's contracts, the operations advertised by the installed Lua consumer,
and the behavior of the matching SQL and native code. A reader alone covers the public listing. An online action
also needs the engine to update its in-memory state and persist it across the next save.

| Workflow | Remaining work or constraint |
| --- | --- |
| Accounts and characters | 0.4 supports creation from JSON and database samples, mark/cancel/purge, native skill rows and millisecond stamina. Built-in account 1 is protected. Stock map town IDs require operator verification. |
| Guild management | 0.4 supports founding, recruitment, leave, removal, rank changes, transfer and dissolution. Leadership transfer records each affected guild hall and updates its representative. The runtime backend also refreshes online sessions, changes guild names and issues notifications. Dissolution settles LAAC-managed wars. Release guild-owned halls and resolve outstanding native wars before dissolving the guild. |
| Guild wars | 0.4 supports the LAAC war start/end commands, native death attribution, settlement, guild notifications and periodic deadlines. The native kill writer records the death ID. The managed-war ledger and frag trigger maintain the score. |
| Houses | 0.4 reads native houses and auctions. Its optional exclusive market supports bids, player sales, listing fees, rent and repossession for the selected world, including guild halls. The native dispatcher handles live bank balances and the stock transfer sequence. The purchase and ownership journals link settlements to the read model. See [installation and recovery](houses.md#tfs-04-rev-3777). |
| Item Shop | 0.4 can resolve the recipient account, character, level and town. Standalone parcels deliver single-item orders online and offline. The Game Bridge supplies stock depot parcels and bundles, account Premium Time and sex-specific outfits/addons. The stock 3777 engine and protocol have no mount system. Check stock client support per cosmetic. Compare standalone delivery separately for every profile. |
| Moderation | 0.4 provides session kick, temple teleport, account ban reads/writes, login restriction and release, and offline forced rename with cache invalidation. The native login guard also checks reconnects. |

For each feature record the mode (direct SQL, standalone GlobalEvent or Game Bridge), online/offline behavior,
required patches and evidence. Missing ports remain open work. Mark an exception only with the specific limitation
in the engine or client and the affected operation. Keep the **Implemented, not tested** running-engine label when
only source review, SQL fixtures or adapter tests are available.

### Follow-up verification

| Test layer | Acceptance evidence |
| --- | --- |
| Database contracts | Separate disposable MariaDB databases for all enabled profiles. Load reviewed schema, then synthetic public/staff/deleted characters, empty and large datasets, tied skills, promotions, environment/player/summon deaths, same-second deaths and repeat syncs. Run with only SELECT on game data. Assert canonical DTOs, cursor completion, per-victim/global limits, stable IDs and absence of duplicate or cross-world rows. |
| LAAC end to end | Exercise real registration/driver selection, System Status, scheduler gating, reconciliation and the public pages on both themes. Missing table/permission, disabled death logging and unsupported clone mode must be distinguishable from a successful empty sync where observable. Preserve the previous good snapshot on source failure. Check feature-disabled and bridge-disabled paths. |
| Engine contract | Use synthetic accounts on a pinned disposable engine and datapack, with legitimate test clients or the engine's own login tests. Verify create → login → save → logout → reload, rejection while pending and restoration after activation. Capture native online and death rows and consume them in LAAC. Include restart and two simultaneous operations for state-changing features. |
| Repeatability | Record engine revision or source archive digest, DDL and fixture fingerprint, applied migration version, build parameters and test output per profile. Run database contracts on PRs and compiled-engine scenarios on scheduled CI. Replace the untested label only for operations and engine versions covered by passing checks. |

Existing SQLite coverage in `TfsGameDriverAccountIntegrationTest` and `TfsGameDriverCharacterIntegrationTest` remains useful for application behavior. MariaDB and engine tests cover trigger effects, source permissions, MEMORY membership and login/save semantics that SQLite cannot establish. The inventory compares stock sources. The 3777 adapter also has a reproducible [disposable MariaDB fixture](../tests/Integration/TfsOperations/legacy-world.py).
With local Compose running, execute `python3 tests/Integration/TfsOperations/legacy-world.py /path/to/3777/schemas/mysql.sql`
from the repository root. It creates a temporary database and user in the local Compose service, installs the stock DDL
and bridge SQL, exercises PHP lifecycle and Lua mail with simulated engine sessions, and removes the database and user afterwards.
This verification does not exercise a live client or boot a game world.
