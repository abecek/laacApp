# Houses: catalog, ownership and primary auctions

## Available functionality

LAAC reads the active profile's native house catalog into its own database. Public house pages, filters,
pagination, character/account ownership links and an administrative catalog use that local publication.
Normal catalog reads do not query TFS on every page request. In `read` mode TFS owns all housing gameplay.
In `read_write` mode LAAC manages primary auctions through source-confirmed escrow and native purchases.
Player resale, Buy Now and portal rent/repossessions are not enabled.

The detail header uses the reusable `x-house.profile` component, accepting the house, presentation service and
resolved public owner. Its optional `headingLevel` supports an embedded heading for future previews; delayed-hover
previews are not enabled. Detail Back links use the shared safe destination and tab-local scroll restoration.

Write activation requires the [native house extension and installation guide](../integrations/tfs/patches/house-auctions/README.md),
not merely the bank patch. New financial intents require all three house capabilities on a fresh bridge heartbeat.
Read mode requires neither extension. Never disable native housing commands merely to install the read catalog.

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
This reference is not an owner's asking price or an auction offer. Write mode uses the separate JSON town-aware
price list. An auction's terms freeze when its initial intent is created, and its countdown starts at the first
source-confirmed bid. Refresh configuration after changing PHP/environment settings.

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
System Status → Features → Houses validates configuration, shows unsettled auction counts, and provides an explicit
house-runtime capability check. Ping success alone does not prove house prerequisites.

## Auction rules and configuration

`FreezeHouseAuctionTerms` and `ReadHouseAuctionPricing` validate immutable terms. `PlaceHouseBid` owns authorization,
capacity reservation and durable intents. `HouseBidPolicy` checks exact integers and bounded deadline extensions.
`GAME_HOUSES_AUCTION_PRICING_PATH` selects a JSON file with a `price_per_sqm` integer and a `towns` object mapping
native town IDs to overriding integer rates. The shipped `resources/game-houses/pricing.example.json` uses
1000 gold/sqm globally and demonstrates town 1 at 1500 gold/sqm; adapt it to the server before write activation.
Unknown fields, malformed IDs, non-integer rates and overflow fail validation rather than silently becoming zero.

Term configuration uses `GAME_HOUSES_AUCTION_DURATION_HOURS` (24), `GAME_HOUSES_AUCTION_MINIMUM_LEVEL` (8),
`GAME_HOUSES_AUCTION_PREMIUM_REQUIRED` (true), `GAME_HOUSES_AUCTION_BID_INCREMENT` (100),
`GAME_HOUSES_AUCTION_ANTI_SNIPING_SECONDS` (0, disabled), and
`GAME_HOUSES_AUCTION_MAXIMUM_EXTENSION_SECONDS` (3600). A DTO captures these values without rereading configuration.

Limits use `GAME_HOUSES_MAXIMUM_PER_CHARACTER` (1), `GAME_HOUSES_MAXIMUM_PER_ACCOUNT` (2),
`GAME_HOUSES_GUILD_HOUSES_SHARED_LIMIT` (true), `GAME_HOUSES_MAXIMUM_GUILD_PER_CHARACTER` (1), and
`GAME_HOUSES_MAXIMUM_GUILD_PER_ACCOUNT` (1). The separate guild-house limits apply only when sharing is false.
Highest and unconfirmed reservations occupy capacity; unknown money never silently frees a slot. Both portal and
source validate capacity. A bidder must be verified, active, linked and own a nonprivileged, nondeleted character.
TFS validates current level, premium, ban/deletion state, live map identity, source owner and source capacity.

The first bid starts an auction only after source confirmation. A zero JSON rate permits a first positive bid;
zero-gold reservations are not created. Bid amounts are whole positive signed-int64 gold, never Lua floating-point
amounts. A leading bidder increases using the same character/reservation and only the difference leaves the bank.
Other characters on that same source account cannot self-outbid. An outbid holder is refunded through a separate
durable release. Anti-sniping adds one frozen window near the deadline, up to its frozen total-extension cap.

House details show requirements, minimum/current bid, deadline and local confirmation status. My Account includes
up to 20 latest own bid/refund entries ordered by the latest submitted bid, including self-increases. Older records
remain in the financial journal but are omitted from this summary. `GAME_HOUSES_ACCOUNT_BIDS_VISIBLE_ROWS` (default
5, range 1..20) controls the number of complete entries visible before the themed vertical scroll area; there is no
pagination. Card heights are measured to accommodate wrapped mobile text. Each entry shows submitted and last status
update dates in UTC. Pending or refused first bids show the submitted amount, not zero confirmed escrow;
refusals include the reason. A refused increase keeps the prior confirmed bid visible and shows the declined
attempt separately. This presentation never changes financial records. Active LAAC auctions participate in the
normal house status/filter independently of
native `bid_end`. Invalid price files close the form with a support notice instead of rendering a free auction.

### Outbid notices

My Account explicitly marks displaced bids as outbid and shows refund status separately. It does not label an
administrative cancellation as a competing bid. Existing bid history can display this distinction without sending
historical emails. A confirmed higher bid records one private email intent per displaced reservation; a pending or
refused higher bid and an increase by the same leading character record none.

`GAME_HOUSES_OUTBID_MAIL_ENABLED=true` controls these emails independently of public house pages. Disabled recording
does not accumulate mail for later backfill. Disabling delivery discards queued unsent intents. Recipient email and
the original active game-account link/character ownership are rechecked before sending; changed recipients are
discarded rather than redirected. The email includes the house, character, old bid and the higher accepted amount,
not the other bidder's identity. It directs the recipient to My Account and never promises an unconfirmed refund.

Scheduler runs `game:houses:dispatch-outbid-mail` every minute; keep the queue worker running. The same command can
dispatch pending intents manually. Queue outages retain the outbox; failed sends retry delivery only, not game funds.
Unique reservation intents and serialized delivery prevent normal replay/concurrent-worker duplicates. SMTP cannot
guarantee exactly-once delivery if it accepts a message and the process fails before recording `sent_at`.
English labels have PL/BR translations; forms use application validation rather than native browser popups.
Bid feedback distinguishes blue informational waiting, green confirmed success and red refusal/error messages;
submitting another bid resets the previous outcome's styling before waiting for its own confirmation.
On a house's detail page, authenticated bidders have a separate private history for the current auction only:
every submitted bid/self-increase, UTC submission date, character, amount and acceptance/refusal reason. It uses
the themed paginator (five attempts per page) and updates with the auction panel. Only the latest confirmed submission
of the current leader is marked Leading bid. Earlier self-increases are marked Replaced by your higher bid;
the last confirmed submission displaced by another bidder is marked Your bid was outbid. A pending or rejected
increase does not replace the previous confirmed leader. These statuses also apply across pagination.
When an outbid reservation in the same auction still consumes the bidder's remaining house capacity, the form
asks them to wait for their previous bid's refund. It does not report this temporary wait as ordinary ownership
limit exhaustion, release money early or block rebidding when the configured limits leave spare capacity.
Completed/cancelled auctions are hidden there; a new auction starts an empty history
for that house without exposing previous rounds or another account's attempts. Financial/admin journals remain intact.

## Settlement, maintenance and edge cases

`game:houses:process-auctions` runs every minute under Scheduler. It reconciles immutable commands before creating
new purchase/refund work, in bounded batches. It runs even when public pages or new bidding are disabled. Keep the
bridge, source house handler and scheduler running until every reservation and result is terminal.

- A queued command is not a confirmed bid/purchase. The result must identify the same reservation, exact amount,
  execution time, and (for purchases) house/owner. Invalid evidence remains locked for investigation.
- A lost response reuses the same ID/payload/expiry. Native receipts are checked before expiry; never-executed
  expired requests are refused. Confirmed expired purchase/refund commands may be replaced safely; unknown ones cannot.
- Closing time blocks new bids even during outages. A delayed settlement does not reopen or extend an auction.
- Eligibility loss at settlement cancels that purchase and schedules the held-money refund, rather than silently
  awarding the house to a runner-up under different conditions. A new auction can start after refunds finish.
- A disappeared/reassigned source house cancels an open auction and refunds holds. A pending source purchase must
  be reconciled first; a stale snapshot cannot replace its terminal financial result.
- Actor and house locks serialize bids. One unresolved bid per house prevents two offers from simultaneously
  claiming the same leading position. Account capacity includes reservations on other auctions.
- Character deletion is blocked by outstanding house funds, even in read mode. In write mode owned houses also
  block deletion. Local house classification cannot change during an active auction.
- `house.purchase.v1` commits escrow capture, owner, acquisition evidence and receipt together with the player-save
  transaction; runtime ownership follows confirmation. During ambiguity, native house-info saves cannot overwrite
  committed ownership with stale memory. Online/offline processing does not disconnect the player.
- Native rejection such as a refund overflow/conflicting escrow leaves an attention state for administration.
  Do not delete journals, reset requests, invent compensation or reuse IDs to resolve it.

**Users → House Auctions** requires `game.houses.view`. Cancellation additionally requires
`game.houses.auctions.manage` and a reason. The listing/detail includes bidders/held funds and an immutable
operation journal. Cancellation refuses unconfirmed source effects; otherwise it stops bids and schedules refunds.

Source-confirmed purchases record original primary price, current acquisition price and explicit guild association.
An explicitly associated guild house links to the guild as public owner, while Nekiro still stores its character
representative in the native `houses.owner` column.
The optional native evidence table is read on sync, preserving unknown imported prices and clearing stale current
acquisition/guild associations after external ownership changes. Guild pages show explicitly associated houses;
local classification alone does not infer ownership from a leader GUID.

Native rent remains authoritative; see the supported [handoff](../integrations/tfs/patches/house-auctions/README.md#rent-handoff-for-this-stage).
Player resale, guild-house succession/dissolution, portal billing, arrears and ban repossession are separate planned
features. No LAAC automatic confiscation runs in read mode.
