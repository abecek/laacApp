# Houses

## Available functionality

LAAC reads the active profile's house catalog from TFS and publishes it in the application database.
Players can browse houses and see their ownership and prices. Administrators can review source data and
manage local classification.

- `read` provides the catalog and ownership information. TFS handles housing gameplay.
- `read_write` also enables LAAC-managed primary auctions and player sales. TFS confirms bids and settles
  purchases. Native rent remains authoritative until LAAC rent is enabled.

## TFS 0.4 rev. 3777

Follow the [stock profile installation guide](../integrations/tfs/stock-profiles.md) to enable the exclusive market for the configured world. LAAC supports primary bids, player sales and Buy Now, listing fees, rent and repossession. For guild halls match `TFS_LEGACY_GUILD_HALLS` to the engine setting. The stock database stores the guild ID as owner. LAAC uses the current leader as its representative.

The engine reserves gold against the character's bank balance. It reads a logged-in player's balance in memory and an offline player's balance from the database. During transfer, TFS follows its native order for moving belongings into the former owner's depot, changing access and recording the owner. The market records each command under its original ID and commits bank movements, escrow and the final receipt together.

If a crash interrupts a transfer, inspect `laac_legacy_house_operations` by command ID. For an `executing` entry with a NULL `run_token`, the bridge revalidates the command and replaces its unused ticket on the next poll. An entry with a non-NULL `run_token` and no final receipt requires operator review. Compare the house owner and ownership journal, the former owner's depot, the character balances and `laac_legacy_house_holds` before settling the discrepancy. The bridge does not repeat an ambiguous native transfer. A confirmed receipt can be read again after restart without another debit. During an offline transfer the market patch saves the former owner’s depot before removing the original items from the tiles. A failed full save leaves the operation unconfirmed.

A local 3777 engine test with MariaDB covered a primary purchase, a Buy Now resale, rent and repossession, guild hall acquisition and repossession, and replay of the same sale after a process restart. The buyers and sellers were offline. Transfers with logged-in players or furnished homes and interruption during the native transfer still require an in-game check.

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
exposed by the house page. **My Houses** resolves ownership through the current user's active source-account
link, displays the owning character beside the house name, and refreshes when the browser tab becomes visible.
Character names link to available public profiles.

Admin **Users Ă˘â€ â€™ Houses** requires `game.houses.view`; metadata edits additionally require `game.houses.manage`.
Edits require a reason and append an immutable before/after record to `game_house_audits`. The form does not accept
an owner ID, rent or bank mutation. Native house deletion and purchase actions are deliberately not exposed.
System Status Ă˘â€ â€™ Features Ă˘â€ â€™ Houses validates configuration, shows unsettled auction counts, and provides an explicit
house-runtime capability check. Ping success alone does not prove house prerequisites.

The detail header uses the reusable `x-house.profile` component, accepting the house, presentation service and
resolved public owner. Its optional `headingLevel` supports an embedded heading for future previews; delayed-hover
previews are not enabled. Detail Back links use the shared safe destination and tab-local scroll restoration.

## Source data: no map or XML dependency

The profile for TFS 1.5 downgrade by Nekiro (8.60) reads `houses` from the game database. Native map saves
populate the name, town ID, rent, tile count, bed count, owner, paid-until value and native auction fields. The
owner is a character GUID for this profile. The optional native `towns` table supplies city names. If names are
missing, configure `town_names` in `config/game-houses.php`; the public fallback is a translated town ID, not a
guessed name.

Neither a house XML file nor the map is supplied to LAAC. After changing a map, allow TFS to save its house data.
Native map saves may leave obsolete house rows behind. The runtime checks that the house exists in the active map
before accepting a bid or transferring ownership. Catalog synchronization only updates the LAAC projection.

The application contract distinguishes character ownership, guild ownership and an optional representative.
LAAC supplies a house reader for TFS 1.5 downgrade by Nekiro (8.60). The source schema lacks a guild-house flag, so
an authorized admin may classify a house locally. Sync preserves
that choice; a future profile's native type takes precedence and cannot be edited as local metadata.

## Configuration and synchronization

```ini
HOUSES_CATALOG_PUBLIC_ENABLED=true
HOUSES_CATALOG_MODE=read
HOUSES_ADVANCED_HOUSE_SYNC_ENABLED=true
HOUSES_ADVANCED_HOUSE_SYNC_SCHEDULE="*/5 * * * *"
HOUSES_ADVANCED_MAXIMUM_ROWS=10000
HOUSES_CATALOG_PER_PAGE=25
HOUSES_ADVANCED_HOUSE_SNAPSHOT_MAX_AGE_TIME=900s
HOUSES_CATALOG_NATIVE_PRICE_PER_SQM=1000
```

`ENABLED` controls public pages and navigation, not source synchronization. The sync schedule is independently
enabled and uses Laravel Scheduler. `MAXIMUM_ROWS` is a safety bound, not a truncation limit: excessive datasets
fail rather than publishing a partial catalog. Page size is 1Ă˘â‚¬â€ś100. The freshness bound controls the public detail
warning and does not modify ownership. Configuration changes follow the application's normal cache workflow.

In read mode, `NATIVE_PRICE_PER_SQM` must manually match TFS `housePriceEachSQM`. TFS does not store this rate in
`houses`, and synchronization does not read `config.lua`. The catalog and detail display a separate base purchase
price: native area multiplied by this rate (59 sqm at 1000 gold/sqm means 59,000 gold). `rent` remains the separate
native periodic fee, including a legitimate zero. An unset/empty rate, -1 (native purchases disabled), malformed
setting, missing area or integer overflow displays Unavailable, not a fabricated zero. An explicit rate of zero
means a zero native base price. Changing this setting does not write to TFS and requires no new snapshot.
Refresh configuration after changing PHP/environment settings.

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

## Enable house auctions in read_write mode

Select **Read and write** under **System Ă˘â€ â€™ Settings Ă˘â€ â€™ Houses Ă˘â€ â€™ Catalog** after installing the native house extension and completing the
market handoff. In this mode players can bid, use Buy Now and manage their own listings from the house detail
page. In `read`, those controls are hidden and the server rejects new bids, purchases and listing changes.
Existing settlement and refund work continues. See the
[native house extension and installation guide](../integrations/tfs/patches/house-auctions/README.md).

The bridge must advertise the relevant source operations on a fresh heartbeat. Primary auctions use
`house.reserve.v1`, `house.purchase.v1` and `house.release.v1`. Player sales use
`house.sale.reserve.v1`, `house.sale.settle.v1` and the shared `house.release.v1`. The explicit **Check house
auction runtime** action distinguishes primary auction capability from resale capability and checks fee operations
when the listing fee is enabled. The check reads bridge capabilities and can run from a read-only installation.

## Primary auctions and bidding rules

A primary auction sells a free house at a starting price set by the server's pricing file. The terms freeze
when the first bid intent is created. The countdown begins when TFS confirms the first bid.

`FreezeHouseAuctionTerms` and `ReadHouseAuctionPricing` validate immutable terms. `PlaceHouseBid` owns authorization,
capacity reservation and durable intents. `HouseBidPolicy` checks exact integers and bounded deadline extensions.
`GAME_HOUSES_AUCTION_PRICING_PATH` selects a JSON file with a `price_per_sqm` integer and a `towns` object mapping
native town IDs to overriding integer rates. The shipped `resources/game-houses/pricing.example.json` uses
1000 gold/sqm globally and demonstrates town 1 at 1500 gold/sqm; adapt it to the server before write activation.
Unknown fields, malformed IDs, non-integer rates and overflow fail validation rather than silently becoming zero.

Term configuration uses `HOUSES_AUCTIONS_SALES_PRIMARY_AUCTION_DURATION_TIME` (24), `HOUSES_AUCTIONS_SALES_BIDDER_MIN_LEVEL` (8),
`HOUSES_AUCTIONS_SALES_PRIMARY_BID_PREMIUM_REQUIRED` (true), `HOUSES_AUCTIONS_SALES_MIN_BID_INCREMENT` (100),
`HOUSES_AUCTIONS_SALES_LATE_BID_EXTENSION_WINDOW_TIME` (0, disabled), and
`HOUSES_AUCTIONS_SALES_LATE_BID_EXTENSION_CAP_TIME` (3600). A DTO captures these values without rereading configuration.

Limits use `HOUSES_AUCTIONS_SALES_MAX_HOUSES_PER_CHARACTER` (1), `HOUSES_AUCTIONS_SALES_MAX_HOUSES_PER_ACCOUNT` (2),
`HOUSES_AUCTIONS_SALES_SHARE_GUILD_PERSONAL_LIMITS` (true), `HOUSES_AUCTIONS_SALES_MAX_GUILD_HOUSES_PER_CHARACTER` (1), and
`HOUSES_AUCTIONS_SALES_MAX_GUILD_HOUSES_PER_ACCOUNT` (1). The separate guild-house limits apply only when sharing is false.
The values above are configuration fallbacks. The sample environment explicitly selects a 48-hour primary
auction, a 1,000 gold bid increment and separate guild-house limits.
Highest and unconfirmed reservations occupy capacity; unknown money never silently frees a slot. Both portal and
source validate capacity. A bidder must be verified, active, linked and own a nonprivileged, nondeleted character.
TFS validates current level, premium, ban/deletion state, live map identity, source owner and source capacity.
To acquire a guild house through either market, bid with a character who is the current leader of a guild.

The first bid starts an auction only after source confirmation. A zero JSON rate permits a first positive bid;
zero-gold reservations are not created. Bid amounts are whole positive signed-int64 gold, never Lua floating-point
amounts. A leading bidder can increase the bid with the same character. The existing reservation is reused and
only the difference leaves the bank. Another character on the same TFS account cannot replace that leading bid.
An outbid holder is refunded through a separate durable release. Anti-sniping adds one frozen window near the
deadline, up to its frozen total-extension cap.

### Bid status and history

House details show requirements, minimum/current bid, deadline and local confirmation status. My Account includes
up to 20 latest own bid/refund entries ordered by the latest submitted bid, including self-increases. Older records
remain in the financial journal but are omitted from this summary. `HOUSES_AUCTIONS_SALES_VISIBLE_ACCOUNT_BID_ROWS` (default
5, range 1..20) controls the number of complete entries visible before the themed vertical scroll area; there is no
pagination. Card heights are measured to accommodate wrapped mobile text. Each entry shows submitted and last status
update dates in UTC. Pending or refused first bids show the submitted amount, not zero confirmed escrow;
refusals include the reason. A refused increase keeps the prior confirmed bid visible and shows the declined
attempt separately. This presentation never changes financial records. Active LAAC auctions participate in the
normal house status/filter independently of
native `bid_end`. Invalid price files close the form with a support notice instead of rendering a free auction.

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


### Outbid notices

My Account explicitly marks displaced bids as outbid and shows refund status separately. It does not label an
administrative cancellation as a competing bid. Existing bid history can display this distinction without sending
historical emails. A confirmed higher bid records one private email intent per displaced reservation; a pending or
refused higher bid and an increase by the same leading character record none.

`HOUSES_AUCTIONS_SALES_OUTBID_MAIL_ENABLED=true` controls these emails independently of public house pages. Disabled recording
does not accumulate mail for later backfill. Disabling delivery discards queued unsent intents. Recipient email and
the original active game-account link/character ownership are rechecked before sending; changed recipients are
discarded rather than redirected. The email includes the house, character, old bid and the higher accepted amount,
not the other bidder's identity. It directs the recipient to My Account and never promises an unconfirmed refund.

Scheduler runs `game:houses:dispatch-outbid-mail` every minute to queue outbid, sale and administrator approval
emails. Keep the queue worker running. The same command dispatches pending intents manually. Queue outages retain
the outbox, and failed sends retry delivery independently of the game transaction.
Unique reservation intents and serialized delivery prevent normal replay/concurrent-worker duplicates. SMTP cannot
guarantee exactly-once delivery if it accepts a message and the process fails before recording `sent_at`.

## Settlement, maintenance and edge cases

`game:houses:process-auctions` runs every minute under Scheduler. It reconciles immutable commands before creating
new purchase/refund work, in bounded batches. A later pass delivers a new purchase command and checks for its
receipt. The auction deadline closes bidding, and ownership changes after TFS confirms settlement. Keep the
bridge, source house handler and scheduler running until every reservation and result is terminal, including
while public pages or new bidding are disabled. For local setup, see [background services](../bin/README.md#background-services).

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

**Users Ă˘â€ â€™ House Auctions** requires `game.houses.view`. For primary auctions, cancellation additionally requires
`game.houses.auctions.manage` and a reason. The detail page includes bidders, held funds and an operation
journal. Cancellation stops new bids and schedules refunds once the source has resolved pending commands.

Source-confirmed purchases record original primary price, current acquisition price and explicit guild association.
The ownership journal assigns a new source revision whenever a house changes owner or its source row is removed
or recreated. Acquisition evidence is bound to that revision. Confirming a purchase with revision tracking enabled
publishes a fresh source snapshot, even if the house changed hands again before LAAC processed the receipt.
An explicitly associated guild house links to the guild as public owner, while the game database still stores its
character representative in the native `houses.owner` column.
The optional native evidence table is read on sync, preserving unknown imported prices and clearing stale current
acquisition/guild associations after external ownership changes. Guild pages show explicitly associated houses;
local classification alone does not infer ownership from a leader GUID.

## Player sales

A player sale auctions a house that already has an owner. An eligible owner can list it from its detail page
or follow **Manage house** from My Account.
The seller sets a starting price and optionally a Buy Now price. Listing, editing, cancellation and Buy Now require
fresh password confirmation and configured TOTP. The auction starts at publication. An owner may change or cancel
the listing before a confirmed leading reservation or pending game command. Guild houses require the current leader
and administrator approval of the exact listing revision. A subsequent edit requires fresh
approval and keeps the original deadline. With
`HOUSES_AUCTIONS_SALES_GUILD_SALE_APPROVAL_MAIL_ENABLED=true` (the default), each submission queues an email with a review
link for active administrators with `admin.access`, `game.houses.view` and `game.houses.sales.approve`.
The worker rechecks permissions before sending. With the setting disabled,
new submissions skip these emails, and the worker discards any pending approval emails it processes.
New listings count toward separate rolling one-hour limits per submitting game account and per selling guild.
Guild listings count as soon as the leader submits them for approval. Edits and administrator approval of an
existing listing use the original slot. A withdrawn or expired publication still counts for its original window.
A private listing closed before publication after fee rejection or return no longer occupies a slot.
Sellers at the limit can see when the next slot opens in the disabled listing button's tooltip.
After guild sale approval, the first publication queues email for verified LAAC recipients in the current roster
and sends personal in-game notices to online guild members, including the leader, and a message to the guild chat.
Cancelling a published guild sale also sends a guild notice. A confirmed guild house purchase announces the
house name in the buyer's guild channel. A resale also announces the sale in the seller's guild channel.

On the first publication of a private resale, LAAC queues a personal notice if the bridge advertises
`house.sale.notice.v1`. The auction scheduler sends the short-lived notice to the game, where the matching
seller character receives it if that character is online. Editing the listing does not create another notice.
Personal in-game listing, bid, purchase, sale and refund messages include the house name.

`HOUSES_AUCTIONS_SALES_RESALE_DURATION_TIME` defaults to `24h`. `HOUSES_ADVANCED_PERSONAL_SALES_PER_HOUR` and
`HOUSES_ADVANCED_GUILD_SALES_PER_HOUR` limit new listings and default to one. Existing auction level,
premium, capacity, bid increments and anti-sniping rules apply. A sale and primary auction share the same active
house slot.

Bidding and Buy Now require a different TFS account from the seller's. This applies to every character on that
account. For a guild house, the current leader's TFS account counts as the seller's. A confirmed bid at or above
the Buy Now price closes the fixed-price option. The leading bidder can use Buy Now with the same character and
pay the difference between the confirmed reservation and the fixed price.

### Private house listing fee

Configure the fee in **System Settings Ă˘â€ â€™ Houses Ă˘â€ â€™ Auctions and sales**.

| Setting | Default | Effect |
| --- | --- | --- |
| `HOUSES_AUCTIONS_SALES_LISTING_FEE_ENABLED` | Off | Charges the character selling a private house when a new listing is published. |
| `HOUSES_AUCTIONS_SALES_LISTING_FEE_MODE` | Fixed | Uses a total in gold or multiplies the rate by the house area in sqm. |
| `HOUSES_AUCTIONS_SALES_LISTING_FEE_GOLD` | 1,000 | Sets the total or the rate according to the selected mode. |

The confirmation dialog shows the payer and fee. Changes to a quote before confirmation require the seller
to review it again. The amount is frozen for the listing after confirmation. The fee applies to private house
resales. Primary auctions and guild listings follow their own existing terms.

TFS reserves the fee from the seller characterĂ˘â‚¬â„˘s bank. LAAC opens the listing and starts the auction only
after TFS confirms capture. If the character has insufficient gold, the house stays unpublished and the seller
can try again after replenishing the balance. Editing an existing listing does not charge it again. Each
new listing after withdrawal or expiry uses the current fee. The fee stays paid after publication even if
the seller withdraws the house or the listing ends without a buyer.

If the house can no longer be published, TFS releases the hold or returns a captured fee to its original payer.
An unknown result stays pending and reconciliation reads the same command until it can determine the outcome.
Find the fee amount on the auction record and its reservation, capture and return in the auctionĂ˘â‚¬â„˘s **Actions**
journal. Keep the bridge and auction scheduler running while outstanding fees are reconciled, including after
disabling the setting. Use **System Status Ă˘â€ â€™ Features Ă˘â€ â€™ Houses Ă˘â€ â€™ Check house auction runtime** to check the
required capabilities. With the fee enabled, new paid listings are refused if any of the four fee operations
is unavailable. See the [TFS installation guide](../integrations/tfs/patches/house-auctions/README.md#4-lua-activation-and-validation).

### Settlement and recovery

TFS settles the sale in one source transaction. The transaction captures escrow, debits any Buy Now top-up,
credits the seller and saves the new owner, the depot or inbox and the house item snapshot. TFS clears house
access lists and resets rent warnings while preserving the paid rent period. For a guild sale, the current
source leader at settlement receives the credit and property. The stored acquisition evidence follows the
guild through a representative change. An unidentified original price stays unknown. Confirmed sales, purchases
and refunds are delivered from the mail outbox independently of gold. Refunds owed to other bidders are
handled separately through confirmed release commands.

An ambiguous source commit keeps affected runtime writes guarded until the receipt is resolved. If the process
restarts after commit, the engine loads the committed ownership, house state and recipient storage from the
source database. Retrying reconciliation uses the original command identity. A stale listing is invalidated and
remaining holds follow the normal confirmed refund flow. A house associated with a guild removed outside LAAC
is excluded from sales and native rent while it requires administrator review.

Administrators can approve or cancel a sale from **Users Ă˘â€ â€™ House Auctions** or the active sale's **Houses**
detail page. Approval uses `game.houses.sales.approve` and accepts an optional reason. Cancellation uses
`game.houses.sales.manage` and requires a reason. **Ownership history** reads source revisions on demand.
For a held house, **Market hold review** describes the operator's recovery steps.

## Native rent and guild leadership

See [LAAC rent](#laac-rent) for the conditions under which LAAC replaces native rent.
The [guild lifecycle](guild-leadership-and-deletion.md#guild-houses-and-dissolution) preserves existing guild houses
when leadership changes and blocks dissolution while a guild house is owned. LAAC rent, arrears and ownership protection are configurable. No LAAC automatic confiscation runs in read mode.

## LAAC rent

In write mode the optional LAAC collector replaces TFS rent when the running engine reports
houseRentPeriod = "never" and advertises the rent capability. The Houses section of **System Status**
provides an explicit runtime check. Set the rent interval, retry interval and protection periods using
durations such as 30d, 2h or 5m. The warning limit applies to regular in-game messages. Any positive limit
also enables a warning when the last automatic attempt fails. When rent emails are enabled, each confirmed
insufficient-funds rejection can send an email. A published bill
retains its amount and protection deadline. A change to the rent interval leaves the current due date in place.
Each payment attempt uses the interval configured when the bridge command is queued to set the next due date
after a successful debit.

The admin house form allows a rent override, including zero to waive rent. An empty override uses
the last synchronized source rent. The audit reason is optional in the admin house form. LAAC records
the change and the administrator in the audit log even when the reason is left blank.
Run game:houses:set-rent with a gold-per-square-metre rate.
Use --town with a source town ID to limit the assignment, --dry-run to preview and --force or -f to
replace existing overrides. Both entry points audit changes in the application database.

Apply the house rent and Market hold patches from the matching profile after the earlier house patches.
When `HOUSES_RENT_OWNERSHIP_PREMIUM_REQUIRED` is enabled, ownership requires an active premium subscription
recorded on the game account. TFS `freePremium` and character group privileges do not extend that subscription.
Leave this requirement disabled on servers where free premium or group privileges should qualify for ownership.
Premium notices run independently of rent collection. The first notice is queued on detection and repeats every
`HOUSES_RENT_PREMIUM_REMINDER_INTERVAL_TIME` (default `1d`) during
`HOUSES_RENT_PREMIUM_GRACE_PERIOD_TIME`. `HOUSES_RENT_NOTICE_MAIL_ENABLED` controls the email copy.
For guild houses, notices go to the leader in game, the guild channel, and the leader and vice-leaders
by email. If the leader remains without premium at the end of the grace period, a separate
premium review opens while billing continues normally. The leader sees it on My Account and
guild members see it on the house and guild pages. Administrators may extend protection, close
the case, or approve repossession. The premium repossession capability is provided by
`009-guild-house-premium-review.diff`, which rechecks source ownership and premium before moving
the items. New sale listings are unavailable while rent is overdue or the house is under ownership review.
A published auction can still conclude under its existing terms. Repossession waits for the auction to close.
Re-enabling the premium requirement grants a fresh grace period to owners whose cases closed because the
requirement was disabled and whose subscriptions are still inactive. A case explicitly closed by an
administrator stays closed for the same ownership and expiry.

Guild rent review and confirmed repossession emails are recorded with the case transition. The scheduler runs
`game:houses:deliver-rent-mail` each minute to deliver pending messages and retry failed attempts.

Install the full bridge Lua set. Its house module advertises supported debit and repossession separately.
The source retains engine receipts in its existing durable operations table. Laravel's scheduler
processes due bills and ownership protection once per minute. Keep bridge reconciliation enabled.

When an overdue guild house enters review, an administrator with house management permission can
extend protection, cancel the bill, or confirm **Repossess guild house**. Repossession requires an
audit reason and the bridge capability provided by 008-guild-house-repossession.diff. TFS verifies
the current guild, leader and house ownership revision before moving the items and freeing the
house in one transaction. If ownership or leadership changes before execution, the command is
rejected and the bill returns to administrator review.

See the [player guide](house-rent-player-guide.md) for payment, warnings, and ownership protection.
