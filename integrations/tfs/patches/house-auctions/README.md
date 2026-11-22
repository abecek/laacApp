# TFS installation for LAAC house auctions and player sales

LAAC supports two [housing modes](../../../../docs/houses.md). In `read`, LAAC publishes the TFS house catalog
for browsing and TFS handles the housing market. The catalog works with the standard game schema and binary.
In `read_write`, LAAC manages auctions for free houses and sales of player-owned houses, including Buy Now.
TFS confirms bids, holds funds and settles purchases for online and offline characters.

This guide covers the `read_write` setup. Install the matching binary changes and database schema, hand off
the market from TFS commands to LAAC, then enable and validate the bridge and application settings.

## Prerequisites and scope

- Use the matching source baseline for TFS 1.4.2, Nekiro 1.5 downgrade, the inspected EK variant, or TFS 1.6.
- A single engine owns the database, `allowClones=false`, all financial tables and `players`/`houses` use InnoDB.
- Full bridge SQL/Lua installation from the [profile guide](../../nekiro-1.5-8.6/README.md).
- Native house handlers cover all four baselines. LAAC currently supplies only the Nekiro house reader/bridge
  profile; installing native handlers does not add a LAAC driver or adapt the datapack Lua for another engine.
- Back up the game DB and source, and stop TFS before installation. Do not erase escrow or receipts for recovery.

## 1. Apply native patches and build

Choose `forgottenserver-1.4.2`, `forgottenserver-1.6`, `nekiro-1.5-8.6` or `nekiro-1.5-8.6-ek` for the actual source.
Apply `002-durable-engine-operations.diff` for bank escrow, `003-house-auctions.diff` for primary auctions,
then `004-house-sales.diff` for player sales. If you also use the guild runtime, apply the matching
`001-guild-runtime-refresh.diff` first and follow the [guild runtime prerequisites](../../README.md#guild-runtime-installation).

Run these commands from the engine source root. The example uses EK. For another variant, change the patch directory.
Apply the guild runtime patch first when the installation uses runtime guild operations.

```bash
git status --short
patch_dir=/path/to/laacApp/integrations/tfs/patches/nekiro-1.5-8.6-ek

# Run these two commands for a guild runtime installation.
git apply --check "$patch_dir/001-guild-runtime-refresh.diff"
git apply "$patch_dir/001-guild-runtime-refresh.diff"

bank_patch="$patch_dir/002-durable-engine-operations.diff"
house_patch="$patch_dir/003-house-auctions.diff"
sale_patch="$patch_dir/004-house-sales.diff"
git apply --check "$bank_patch"
git apply "$bank_patch"
git apply --check "$house_patch"
git apply "$house_patch"
git apply --check "$sale_patch"
git apply "$sale_patch"
cmake -S . -B build-laac
cmake --build build-laac --parallel 2
```

The diffs contain all required C++ changes. Deploy the built binary using the server's normal procedure.

## 2. Install financial SQL

Copy the following repository files into `data/laac-bridge/sql/` on the game host:

- `integrations/tfs/patches/engine-operations/001_engine_operations.sql`;
- `integrations/tfs/patches/house-auctions/001_house_auctions.sql`;
- `integrations/tfs/patches/house-auctions/002_house_ownership.sql`.

Install them in order into the **game** database (in addition to the complete bridge sequence):

```bash
cd data/laac-bridge/sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_engine_operations.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_house_auctions.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 002_house_ownership.sql
```

The installers preserve records on repetition. The TFS DB principal needs SELECT/INSERT/UPDATE on
`engine_operations`, `engine_bank_reservations`, `engine_house_claims`, `engine_house_owners`, and its normal player,
account and house access. The ownership installer defines triggers on `houses` and `engine_house_owners`.
Keep its trigger definer and privileges available to record ownership events and bind purchase evidence during
native saves. Grant LAAC SELECT on `engine_house_owners` and `engine_house_ownership_events` so it can publish
source revisions and acquisition evidence. Keep installer privileges separate from runtime credentials.

For guild leadership in Nekiro runtime mode, grant the TFS principal SELECT on `engine_house_ownership_events`
and SELECT/INSERT/UPDATE on `engine_house_representative_transfers`. Install the current guild runtime SQL and
Lua from the profile guide. The engine reads the committed transfer evidence before refreshing the house in memory.
Grant the LAAC game database principal SELECT on `engine_house_representative_transfers` to refresh the affected
houses and display representative changes in ownership history.
For player sales, grant both readers SELECT on `engine_house_market_holds`. The TFS runtime needs its native
write permissions on `players`, `houses`, `house_lists`, `tile_store` and the recipient storage table
(`player_depotlockeritems` on Nekiro and `player_inboxitems` on 1.4.2 and 1.6). These tables participate in the
same InnoDB transaction. Guild deletion and ownership triggers write the quarantine journal under their definer.

## 3. Disable competing native market writers

For `read_write`, remove or comment out these registrations in `data/talkactions/talkactions.xml`:

```xml
<!-- LAAC owns housing purchases and market changes in read_write mode. -->
<!-- <talkaction words="!buyhouse" script="buyhouse.lua" /> -->
<!-- <talkaction words="!sellhouse" separator=" " script="sellhouse.lua" /> -->
<!-- <talkaction words="!leavehouse" script="leavehouse.lua" /> -->
```

Do not delete their scripts. If the server registers equivalent RevScripts, custom commands, another AAC or a
startup auction resolver, disable those writers too. Search its datapack/source for `highest_bidder`, `bid_end`,
`setOwnerGuid`, `setOwner` and housing talkactions. The inspected Nekiro core loads `houses.owner` on startup;
it has no competing startup auction settlement routine to remove. Custom forks must be reviewed explicitly.
An existing native auction (`bid_end != 0`) is never eligible for a LAAC primary auction. Resolve it under its own
system before handing the market over; LAAC does not clear native bids or refund unknown external money.

### Rent handoff for this stage

Keep native `houseRentPeriod` and `Houses::payHouses()` enabled so TFS continues handling rent, arrears and
repossession. A primary purchase persists its initial paid-until value according to the native period;
the native owner/rent behavior remains authoritative afterwards. Free houses under LAAC bidding have owner zero,
so native rent must not be made into a second auction system. If native rent/custom code later ends ownership,
the next sync reflects that source state; an old LAAC sale receipt is not authority to restore ownership.

Guild succession, dissolution and market holds follow the
[guild lifecycle rules](../../../../docs/guild-leadership-and-deletion.md#guild-houses-and-dissolution).

## 4. Lua, activation and validation

Copy `lua/house_auctions.lua` from the profile into `data/laac-bridge/house_auctions.lua`, together with the complete
current profile/generic Lua file set. The bootstrap loads the module through `engine.lua` wrappers.
In `bridge-settings.lua` set:

```lua
allow_house_auctions = true,
house_market_exclusive = true,
```

`house_market_exclusive` is the operator's explicit acknowledgement that competing market writers above are off.
When false, the bridge advertises only refunds. Primary auction operations require the primary native handlers
and transactional storage. Resale operations also require the matching resale handlers and storage. Keep the
bridge and refund handler running while reservations are outstanding.

In LAAC, select `GAME_HOUSES_MODE=read_write`, adapt the JSON price list and requirement/limit settings, refresh the
configuration cache and run application migrations and permission seeding. Keep Scheduler and the queue worker
running for reconciliation and email delivery.
In System Status → Features → Houses, **Check house auction runtime** reports whether the bridge advertises
primary auction and player sale operations on a fresh heartbeat. Check the running binary, source schema and Lua
when the primary check passes and player sales are unavailable. Validate settlement with the scenarios below. Use the
round-trip bridge test to verify delivery separately.

## 5. Acceptance, observation and recovery

Run the [primary auction scenarios](../../../../docs/functional-testing.md#primary-house-auctions) and the
[player sale and guild house scenarios](../../../../docs/functional-testing.md#player-house-sales-and-guild-houses).
In particular test an online and an offline bidder, own-bid increases, outbid refunds and a completed acquisition.
Money stays in escrow until a source-confirmed release/capture. `game:houses:process-auctions` can reconcile manually;
Scheduler calls it every minute even if public pages/new bidding are disabled.

Commands log `[command-id][LAAC bridge][INFO] operation=house.*.v1 code=...`; errors use the same correlated prefix.
An unknown result stays locked. An expired, never-executed command is rejected; a prior native execution is resolved
before considering expiry. A confirmed expired refund/purchase may receive a fresh intent, but an uncertain one never
does. No terminal purchase result may be replaced by a later refund or stale source read.

Administrative cancellation refuses a pending source command. Once safe, it stops bids and schedules refunds;
it does not pretend money already returned. An explicit source conflict/overflow may require operator verification.
Database rollback must preserve financial receipts/reservations consistently; restoring old source data independently
of LAAC's journal requires investigation, not automatic invention of replacement money.

Artifact boundary tests (no private engine checkout required):

```bash
python3 tests/Integration/TfsOperations/run-house.py --variant nekiro-1.5-8.6
python3 tests/Integration/TfsOperations/run-house.py --variant nekiro-1.5-8.6-ek
python3 tests/Integration/TfsOperations/run-house.py --variant forgottenserver-1.4.2
python3 tests/Integration/TfsOperations/run-house.py --variant forgottenserver-1.6
```

These compile the shipped native patch with address/undefined-behavior sanitizers against deterministic save/DB/house
boundaries. They do not replace a full build and live acceptance on the operator's custom engine/datapack.

## Why the extension is needed on these baselines

All four engines already expose `House:setOwnerGuid` and implement native runtime ownership and rent. The extension
uses `House::setOwner` when applying confirmed ownership in memory. Their native buy-house scripts debit money and change
ownership as separate operations; neither the scripts nor the `highest_bidder` schema provide durable request
receipts, auction escrow/increases/refunds or an atomic bank/ownership/receipt commit. The bank patch `002` supplies
generic escrow but does not include house validation or ownership in its capture transaction. `003` adds that
coordination and protects ambiguous commits against stale map saves. `004` extends settlement to occupied houses
by committing buyer and seller balances, ownership, outgoing items and the source receipt together, then applying
the confirmed result in memory.

The 1.4.2 and 1.6 inspected schemas retain character GUID ownership, the same auction columns and premium expiry.
TFS 1.6 uses namespaced configuration access and no `asLowerCaseString` helper; its diff adapts those APIs.
None of these compatibility statements applies automatically to custom forks or TFS 1.8 guild-owned houses.

### Native operations and transport

The bridge delivers requests through `Game.executeOperation` and reads native receipts through
`Game.getOperationResult`. Primary auctions use `house.reserve.v1`, `house.release.v1` and `house.purchase.v1`.
Player sales add `house.sale.reserve.v1` and `house.sale.settle.v1`. TFS owns financial settlement. During an
uncertain purchase, the runtime guards against stale saves. After a restart it loads the committed state from
the game database.

The `003` patch updates `src/operationlua.inc` to accept up to 32 named fields, up from 16 in the bank adapter.
Primary auction handlers require 17 fields and resale handlers require 26. Keep the adapter change with the
native handlers when building.
