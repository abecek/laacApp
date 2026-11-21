# Primary house auctions: native settlement and installation

This extension adds `house.reserve.v1`, `house.release.v1` and `house.purchase.v1` to the existing generic
`Game.executeOperation` / `Game.getOperationResult` API. It supports online and offline characters without logout.
It is required only for LAAC `read_write` housing. Read-only catalogs need no patch, extra SQL or housing Lua.

The dispatcher is a delivery mechanism, not the financial authority. TFS saves bank reservations, purchase capture,
house ownership and the immutable native receipt together. Runtime ownership follows the confirmed receipt.
An unconfirmed purchase blocks `saveHouseInfo()` from overwriting SQL with stale runtime ownership. Restarting after
a commit loads the committed house owner normally. No public talkaction or arbitrary SQL executor is introduced.

## Prerequisites and scope

- TFS 1.4.2, Nekiro 1.5 downgrade / inspected EK variant, or TFS 1.6, with the matching bank patch `002` applied.
- A single engine owns the database, `allowClones=false`, all financial tables and `players`/`houses` use InnoDB.
- Full bridge SQL/Lua installation from the [profile guide](../../nekiro-1.5-8.6/README.md).
- Native house handlers cover all four baselines. LAAC currently supplies only the Nekiro house reader/bridge
  profile; installing native handlers does not add a LAAC driver or adapt the datapack Lua for another engine.
- Back up the game DB and source, and stop TFS before installation. Do not erase escrow or receipts for recovery.

## 1. Apply native patches and build

Choose `forgottenserver-1.4.2`, `forgottenserver-1.6`, `nekiro-1.5-8.6` or `nekiro-1.5-8.6-ek` for the actual source.
From the engine source root (the example selects EK; substitute the directory in both paths):

```bash
git status --short
bank_patch=/path/to/laacApp/integrations/tfs/patches/nekiro-1.5-8.6-ek/002-durable-engine-operations.diff
house_patch=/path/to/laacApp/integrations/tfs/patches/nekiro-1.5-8.6-ek/003-house-auctions.diff
git apply --check "$bank_patch"
git apply "$bank_patch"
git apply --check "$house_patch"
git apply "$house_patch"
cmake -S . -B build-laac
cmake --build build-laac --parallel 2
```

All required C++ is embedded in the diffs; no maintainer templates/generators are installed.
The house diff also updates `src/operationlua.inc`: its transport ceiling is 32 fields, while each house handler
requires exactly its 17 named fields. Keep this adapter change with the native house handlers when building;
the original bank adapter's 16-field limit cannot carry a house request.
Deploy the built binary using the server's normal procedure. Patch application alone does not change a running binary.

## 2. Install financial SQL

Copy the following repository files into `data/laac-bridge/sql/` on the game host:

- `integrations/tfs/patches/engine-operations/001_engine_operations.sql`;
- `integrations/tfs/patches/house-auctions/001_house_auctions.sql`.

Install both into the **game** database (in addition to the complete bridge sequence):

```bash
cd data/laac-bridge/sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_engine_operations.sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME < 001_house_auctions.sql
```

Both installers preserve records on repetition. The TFS DB principal needs SELECT/INSERT/UPDATE on
`engine_operations`, `engine_bank_reservations`, `engine_house_claims`, `engine_house_owners`, and its normal player,
account and house access. LAAC does not directly mutate these financial tables. Its house reader may SELECT
`engine_house_owners` to publish acquisition evidence. Keep installer privileges separate from runtime credentials.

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

Keep native `houseRentPeriod` and `Houses::payHouses()` enabled. LAAC does **not** bill rent, enforce arrears or
repossess houses in this stage. The purchase persists its initial paid-until value according to the native period;
the native owner/rent behavior remains authoritative afterwards. Free houses under LAAC bidding have owner zero,
so native rent must not be made into a second auction system. If native rent/custom code later ends ownership,
the next sync reflects that source state; an old LAAC sale receipt is not authority to restore ownership.

Do not add a LAAC rent cron or disable native rent on the assumption that this extension implements billing.
The later rent milestone supplies the replacement. Player resale and guild-house succession/dissolution belong to
the following house lifecycle stage, not this primary-market installer.

## 4. Lua, activation and validation

Copy `lua/house_auctions.lua` from the profile into `data/laac-bridge/house_auctions.lua`, together with the complete
current profile/generic Lua file set. The bootstrap loads the module through `engine.lua` wrappers.
In `bridge-settings.lua` set:

```lua
allow_house_auctions = true,
house_market_exclusive = true,
```

`house_market_exclusive` is the operator's explicit acknowledgement that competing market writers above are off.
When false, new reserves and purchases are not advertised; refunds remain available. Missing native handlers or
nontransactional/missing financial tables advertise no house capabilities at all. Never disable the bridge or
refund handler while reservations are outstanding.

In LAAC, select `GAME_HOUSES_MODE=read_write`, adapt the JSON price list and requirement/limit settings, refresh the
configuration cache, run normal application migrations and permission seeding, and keep Scheduler running.
System Status → Houses → **Check house auction runtime** must confirm all three capabilities on a fresh heartbeat.
Use the existing round-trip bridge test separately: ping success alone does not prove house prerequisites.

## 5. Acceptance, observation and recovery

Run the [house auction scenarios](../../../../docs/functional-testing.md#primary-house-auctions).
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

All four engines already expose `House:setOwnerGuid` and implement native runtime ownership and rent. The patch
reuses `House::setOwner` rather than replacing that logic. Their native buy-house scripts debit money and change
ownership as separate operations; neither the scripts nor the `highest_bidder` schema provide durable request
receipts, auction escrow/increases/refunds or an atomic bank/ownership/receipt commit. The bank patch `002` supplies
generic escrow but does not include house validation or ownership in its capture transaction. `003` adds that
coordination and protects ambiguous commits against stale map saves. It is not required for ordinary native
house purchases or read-only LAAC catalogs.

The 1.4.2 and 1.6 inspected schemas retain character GUID ownership, the same auction columns and premium expiry.
TFS 1.6 uses namespaced configuration access and no `asLowerCaseString` helper; its diff adapts those APIs.
None of these compatibility statements applies automatically to custom forks or TFS 1.8 guild-owned houses.
