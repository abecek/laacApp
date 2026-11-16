# Houses: source catalog and ownership

## Available functionality

LAAC reads the active profile's native house catalog into its own database. Public house pages, filters,
pagination, character/account ownership links and an administrative catalog use that local publication.
They do not query TFS on every page request. The current implementation is **read-only**: no LAAC bids,
escrow, ownership transfers, resale or rent collection are enabled.

The detail header uses the reusable `x-house.profile` component, accepting the house, presentation service and
resolved public owner. Its optional `headingLevel` supports an embedded heading for future previews; delayed-hover
previews are not enabled. Detail Back links use the shared safe destination and tab-local scroll restoration.

The broader 10.2.8 milestone remains in progress. Selecting `read_write` does not enable purchases: System Status
reports the missing durable house-settlement implementation. No money moves and no native purchase path should
be disabled on the strength of installing this catalog alone.

## Source data: no map or XML dependency

Nekiro reads `houses` from the game database. Native map saves populate the name, town ID, rent, tile count,
bed count, owner, paid-until value and native auction fields. The owner is a character GUID for this profile.
The optional native `towns` table supplies city names. If names are missing, configure `town_names` in
`config/game-houses.php`; the public fallback is a translated town ID, not a guessed name.

Neither a house XML file nor the map is supplied to LAAC. After changing a map, allow TFS to save its house data.
Native map saves may leave obsolete house rows behind; a database snapshot is not proof that every record still
exists in the running map. Future runtime purchase validation must check the actual house before accepting a bid
or transferring ownership. Catalog synchronization does not delete source rows or repair the map.

The application contract distinguishes character ownership, guild ownership and an optional representative.
Only the Nekiro reader is implemented. The other supplied reference engines do not automatically gain a house
profile. Nekiro has no native guild-house flag: an authorized admin may classify a house locally. Sync preserves
that choice; a future profile's native type takes precedence and cannot be edited as local metadata.

## Configuration and synchronization

```ini
GAME_HOUSES_ENABLED=true
GAME_HOUSES_MODE=read
GAME_HOUSES_SYNC_ENABLED=true
GAME_HOUSES_SYNC_SCHEDULE="*/5 * * * *"
GAME_HOUSES_MAXIMUM_ROWS=10000
GAME_HOUSES_PER_PAGE=25
GAME_HOUSES_STALE_AFTER_SECONDS=900
GAME_HOUSES_NATIVE_PRICE_PER_SQM=1000
```

`ENABLED` controls public pages and navigation, not source synchronization. The sync schedule is independently
enabled and uses Laravel Scheduler. `MAXIMUM_ROWS` is a safety bound, not a truncation limit: excessive datasets
fail rather than publishing a partial catalog. Page size is 1–100. The freshness bound controls the public detail
warning and does not modify ownership. Configuration changes follow the application's normal cache workflow.

In read mode, `NATIVE_PRICE_PER_SQM` must manually match TFS `housePriceEachSQM`. TFS does not store this rate in
`houses`, and synchronization does not read `config.lua`. The catalog and detail display a separate base purchase
price: native area multiplied by this rate (59 sqm at 1000 gold/sqm means 59,000 gold). `rent` remains the separate
native periodic fee, including a legitimate zero. An unset/empty rate, -1 (native purchases disabled), malformed
setting, missing area or integer overflow displays Unavailable, not a fabricated zero. An explicit rate of zero
means a zero native base price. Changing this setting does not write to TFS and requires no new snapshot.
This reference is not an owner's asking price or an auction offer. It is not used as write-mode auction pricing;
the planned JSON town-aware auction price list remains separate. Refresh configuration after changing either setting.

```bash
bin/artisan migrate
bin/artisan db:seed --class=AdminPermissionSeeder
bin/artisan game:sync:houses --dry-run
bin/artisan game:sync:houses
```

Dry runs do not write projections or synchronization journals. Successful snapshots publish atomically; only a
complete validated snapshot marks absent rows as missing. Failed reads, malformed rows and excessive snapshots
preserve the previous publication. Missing rows disappear from public pages but remain available to admin review.
Reappearance restores the same scoped row and its local classification. Snapshot identity includes server, driver,
profile and native house ID; switching profiles cannot expose the previous profile's records.

## Public and administrative pages

`/houses` supports literal name search, town/type/state filters, name/size/price/rent sorting and pagination.
Type remains a filter rather than a table column. The compact Price column shows the base purchase price;
price sorting runs before pagination and keeps unavailable prices last in either direction.
Search filters apply on submission. Sorting and page size belong to the results toolbar, update immediately and
return to the first page without applying unfinished filter edits. Reset filters clears both applied and draft
filters and returns to page one, preserving sorting and page size. Horizontal table scrolling uses the shared
theme scrollbar and supports keyboard focus; controls and pagination stay outside the scrollable table.
`/houses/{houseId}` uses the local LAAC ID, shows source information and returns through the shared safe Back
mechanism. Names are escaped. Native auction deadlines are displayed as source state, not as LAAC auction terms.
An elapsed native auction is awaiting settlement, not a free home. Private or protected character owners are not
exposed by the house page. My Account resolves ownership through the current user's active source-account link.

Admin **Users → Houses** requires `game.houses.view`; metadata edits additionally require `game.houses.manage`.
Edits require a reason and append an immutable before/after record to `game_house_audits`. The form does not accept
an owner ID, rent or bank mutation. Native house deletion and purchase actions are deliberately not exposed.
System Status → Features → Houses reports page/sync enablement and the unavailable write-mode prerequisite.

## Remaining 10.2.8 implementation

- Guild-profile ownership links with explicit guild/representative association; local classification alone does
  not prove that a particular guild owns a house.
- JSON base price per sqm with town overrides and frozen auction terms.
- Character/account ownership limits and highest-bid reservations, premium/level rules and deletion guards.
- First-confirmed-bid auction creation, bid increments, optional anti-sniping and concurrency control.
- Durable reserve/refund orchestration through the bridge, preserving IDs across uncertain outcomes.
- A source-confirmed primary purchase with safe ownership settlement and crash/retry recovery. Existing bank
  capture and `House:setOwner()` must not simply be treated as one atomic operation.
- Runtime capability/prerequisite validation and complete copy/replace/remove instructions for competing TFS
  purchasing, resale and native auction paths. Leave those native paths intact until the replacement is ready.
- Full end-to-end online/offline financial acceptance tests, not only catalog tests.

Read mode needs no bridge or native engine-operations patch. Planned write-mode auctions require that extension
**and** compatible house handlers/settlement; see [engine operations](engine-operations.md).
Native rent remains untouched until the later rent milestone supplies a supported handoff. Player sales and
guild-house lifecycle belong to 10.2.9; rent, arrears, premium revalidation and permanent-ban repossession with a
protection period belong to 10.2.10. No automatic confiscation runs in read mode.
