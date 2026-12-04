# Near-Term Roadmap

This roadmap separates the delivered baseline from upcoming work. Future scope can change after schema inventory
and design review. The application targets one game world; multi-world is outside the current roadmap.

Operator-facing non-secret settings gain admin-editable database overrides in 10.2.12, retaining `.env`/Laravel config
as deployment defaults. Keep configuration access behind application services so that adding overrides does not
spread environment reads through business logic. Credentials, secrets and bootstrap settings remain deployment-managed.

## Milestone 10.2.11: TFS profile and Game Bridge coverage

Before publication, supply the missing Game Bridge integrations listed in the
[TFS compatibility matrix](../README.md#tfs-compatibility). Implement them against each engine's source and SQL schema.

| Target | Deliverables |
| --- | --- |
| TFS 1.4.2 and TFS 1.6 | Wire the LAAC profiles to the existing native patch sets. Supply the matching Lua handlers, SQL installers and installation instructions for each version. |
| TFS 0.4 rev. 3777 | Adapt the LAAC profile, Lua GlobalEvent and SQL installers to the legacy APIs and world-scoped schema. Supply the native patches required by the advertised operations. |

This step covers implementation only. As each integration ships, link its files from the matrix and label the new
scope **Implemented, not tested**. Retain the existing evidence for account operations and native boundary tests.
Runtime validation is a follow-up. The optional TFS 1.8 fork is outside this release requirement.

### Character data across TFS profiles

The next integration priority is to ship **bulk character synchronization, the online player list and death
history** for `tfs-0.4`, `tfs-1.4.2` and `tfs-1.6`. These features use the existing LAAC synchronization
workflows and public pages. Each profile needs readers verified against its own source schema.

See the [profile implementation plan and engine evidence](tfs-profile-expansion.md) and
[table-by-table SQL comparison](tfs-profile-schema-deltas.md) for the implementation and subsequent verification.

For each target profile:

- Verify the character and skill columns, staff visibility rules, online membership, and the representation
  of victims, killers and environmental deaths against that distribution.
- Exercise all three readers against representative schema fixtures. Check the resulting public character
  profiles, highscores, online list, and both global and per-character death history.
- Advertise each verified capability in the driver and update the [compatibility matrix](../README.md#tfs-compatibility)
  as it ships.

### Standard installation without Game Bridge

The target for an installation connected to TFS is to read the world through the `game` SQL connection and use
direct SQL through `game_runtime` by default for supported account, character and shop operations. A stock engine
and datapack should suffice, with no LAAC C++ patches or Lua scripts. Operators must be able to select read-only
access explicitly. This policy concerns writes to TFS. Accounts, content and support tickets in LAAC retain their
normal application-database workflows.

- Verify account provisioning and managed credential changes, plus character creation and delayed deletion, with the
  bridge disabled. Publish the exact grants and supported operations per profile. Exercise explicit read-only access
  at the form, command and background-job entry points.
- Extend the profile checks above to guilds, recorded wars and houses. In this installation TFS owns membership,
  wars, ownership, auctions and rent. LAAC imports and displays them. Test the ordinary house catalog with only the
  read connection configured, and character visibility against the unmodified 8.60 schema.
- Add direct shop delivery per product type where the profile can persist the reward safely. Verify online saves,
  offline delivery, concurrent login and recovery after a crash. Reuse the order ID across retries and keep the
  delivery backend fixed for each accepted order. Surface any delivery that must wait for logout before purchase.

Already available: account provisioning and managed credential changes default to direct SQL once a supported
driver and runtime credentials are configured. The admin confirmation dialogs for kick, temple teleport, name strike
and game-scoped security hold release explain when Game Bridge is disabled. Portal-only holds can be released locally.

## Delivered Baseline

### 10.2.3 — Character Highscores

The public character eligibility boundary also governs the paginated level ranking. It uses hidden experience and
stable character fields only as tie-breakers, supports driver-resolved vocation groups and 25/50/100-row pages, and
reads exclusively from the indexed application read model. The single-world UI exposes no redundant world selector
or URL parameter. Filtered and paginated variants remain noindex while the base localized route is canonical.

### 10.2.3.1 — TFS Character Profile Decoupling

Explicit package contracts define character schema semantics and public vocation presentation. The generic
bulk reader uses those contracts. Each driver instance for TFS 1.5 downgrade by Nekiro (8.60) receives a fresh,
profile-scoped schema, vocation catalog, public-vocation policy, and reader graph. This prevents one profile's cached
XML or aliases from leaking into another resolved driver while preserving the current single-world runtime behavior.
The profile implementation lives under `packages/laac/tfs-game-driver/src/Profiles/Nekiro`.

### 10.2.3.2 — Project Architecture Graph Report

The checked-in Graphify report records a point-in-time map of source and documentation relationships, with generated
Filament assets excluded. It is an analysis artifact, not a live specification; source code and maintained reference
documentation take precedence when the report diverges after later edits.

### 10.2.4 — Online Character Snapshots

The profile for TFS 1.5 downgrade by Nekiro (8.60) captures online membership through one bounded source query
and publishes it atomically into local tables. The localized public list has 25/50/100-row pagination, shared
character eligibility, stale-data warnings, and profile status only for fresh compatible snapshots. Source
failures preserve the previous list, while successful empty reads publish zero membership. The command supports
dry-run validation without persistence; online scheduling is opt-in. Regression coverage includes transaction
rollback, duplicate/cursor checks, locking, and a disposable MariaDB MEMORY source test. Multi-world remains
outside scope.

### 10.2.4.1 — Skill Highscores

Highscores expose driver/profile-declared categories, descending skill rankings, vocation filtering, and
25/50/100-row pagination within a global default top-200 ceiling applied after filtering. Bulk synchronization
for TFS 1.5 downgrade by Nekiro (8.60) publishes normalized skills atomically with characters, preserves exact
progress tie-breakers, and accepts values below ten. The TFS package shares its standard catalog while profiles
own source mappings. Trusted custom-profile registration supports additional skills without modifying the
official package. See [Highscores](highscores.md) for configuration, publication semantics, and extension
examples.

### 10.2.5 — Character Death History

The profile for TFS 1.5 downgrade by Nekiro (8.60) publishes separate global and per-character history windows
in one atomic death snapshot. Public lists and profiles apply local visibility rules without querying the game
database. The schedule defaults to every five minutes on supported profiles; limits and scheduling are
configurable. See [Character Death History](deaths.md).

### 10.2.5.2 — Character Profile Presentation and Mobile Navigation

The mobile-first public profile brings together character identity, observed skills, and recent deaths from local
projections. Guild membership links come from the guild read model; house fields remain unavailable. Outfit and equipment have
independent display flags and show an unavailable message when enabled without data.

### 10.2.5.3 — Game Account Dashboard

The private account dashboard shows compatible game-account links and owned characters from LAAC projections.
Existing character rows do not depend on a bulk sync checkpoint to appear. Runtime creation publishes a confirmed
character through an immediate account snapshot; see [Character creation](character-creation.md).

### 10.2.5.4 — Game Account Bans

Independent account-ban snapshots, configurable fresh public profile badges, a read-only admin grid and operation
journal, and synchronous impose/shorten/lift actions require a configured technical moderator and separate permissions
for writes. Managed portal bans restore prior restrictions only after authoritative verification, accounting for
email activation completed during the ban. Unknown commits are
reconciled without replaying game writes. See [Game Account Bans](bans.md) for setup and failure behavior.

Verified linked external bans are mirrored too, preserving older portal restrictions. Affected owners can authenticate
only into a private ban-information view. Optional engine-side enforcement is described under
[runtime bans](bans.md#runtime-enforcement-and-administrative-kick); SQL-only mode does not kick sessions.

Ban impositions, shortenings, and early lifts use a durable private email outbox and queued delivery, including first observations
of linked external bans. Repeated synchronization does not repeat notices; ordinary expiry sends no mail.

### 10.2.6 — Runtime Character Creation and Public Visibility

Delivered: verified active users can create characters through profile-owned database/JSON templates with starter
equipment, explicit spawn/town and optional initial storage/spells. Confirmed writes trigger an immediate account
snapshot; durable intents prevent unsafe insert retries. Admin per-character visibility is audited and survives sync.
See [Character creation](character-creation.md) for activation, profile extension points and recovery requirements.

### Character Profile Images

Character avatar/background uploads are implemented independently of guild work: private modal previews,
configurable raster validation, owner removal, permission-controlled admin moderation, audit and orphan cleanup.
See [Character images](character-images.md) for configuration and functional checks.

## Guilds and Character Lifecycle

Delayed character removal is implemented separately from guild work: fresh password/TOTP confirmation, a configurable
7-day default delay, source login blocking, admin-only source-verified cancellation, scheduled purge, two durable owner
emails and slot counters. See [Delayed Character Deletion](character-deletion.md) for guarantees and limitations.

### 10.2.7 — Guilds, Recruitment and Guild Wars

Guild/rank/member/invitation and war/kill snapshots feed localized public pages and character guild links independently
of LAAC account reconstruction. Eligible offline founders can create guilds through a journaled source transaction
and immediate guild refresh. Local descriptions, private avatars, recruitment settings, applications and invitations
support fresh source-authority checks and permission-controlled admin grids/moderation. See [Guilds](guilds.md).

Online membership and lifecycle changes use the v2 runtime bridge described below. Rank-definition edits remain
deferred. Runtime war writes require the complete war integration, including the death hook and native refresh.

### 10.2.7.1 — Generic Game Bridge and Offline Guild Admission

An opt-in command bus uses profile-provided runtime transport, durable intents and source acknowledgements.
Operator-installed Lua GlobalEvents dispatch versioned handlers; offline guild admission uses one idempotent SQL
procedure CALL without core changes. Portal acceptance reserves requests until confirmed and refreshes membership
after source success. Timeouts reconcile the existing command. See [installation/recovery](../integrations/tfs/README.md).

### 10.2.7.2 — Guild Member Management

Versioned profile handlers support offline Leave/Kick and assignments between existing member/vice-leader ranks.
Private member management, profile invitation controls and durable recruitment history cover the account-facing
workflow. See [member management](guild-member-management.md) and the
[recruitment case matrix](guild-recruitment-lifecycle.md) for rules, permissions and recovery.

### 10.2.7.3 — Leadership Transfer, Succession and Guild Deletion

Profile-owned bridge handlers support unilateral offline transfer, deterministic succession after an indefinite
leader ban, permission-controlled admin intervention and cancellable delayed dissolution. Successful complete
snapshots archive externally deleted guilds without discarding audit or uncertain commands. See
[leadership and dissolution](guild-leadership-and-deletion.md) for requirements, source installation and recovery.

### 10.2.7.4 — Ban Runtime and Administrative Kick PoC

Optional source-owned handlers execute ban imposition/shortening/lifting. New bans relocate online account sessions
to their own town temple and disconnect them; a separate permission-controlled character kick on Public User detail
has no teleport or ban effect. Durable command receipts distinguish source commit from runtime enforcement;
bounded source reconciliation can also enforce external active bans. Legacy direct writes remain explicit, with no
automatic fallback. See [runtime bans](bans.md#runtime-enforcement-and-administrative-kick) and
[operator installation](../integrations/tfs/README.md#account-bans-and-administrative-kick).
Guild runtime synchronization without disconnection uses the dedicated integration below.
The operator must install/enable SQL/Lua and complete live-server acceptance before enabling the enhanced path.

### 10.2.7.5 — Guild Runtime Preparation and Diagnostic PoC

Optional version-specific engine patches expose `Game.refreshGuild(guildId)`. A privileged admin diagnostic sends
`guild.refresh.v1` through the existing bus and reports confirmed runtime outcomes without modifying SQL membership
or LAAC projections. The diagnostic itself does not change admission/member/lifecycle guards; business runtime
integration uses the separate v2 handlers below. See [the diagnostic](guild-runtime-refresh.md)
and [engine patches](../integrations/tfs/patches/README.md).

### 10.2.7.6 — Guild Runtime Integration

Versioned source handlers support online admission, Leave/Kick, rank assignments, leadership transfer, succession,
admin intervention and final dissolution through the native refresh API, without disconnection. Durable execution
evidence separates SQL commit from engine confirmation; recovery never repeats a confirmed business mutation.
All Lua engine APIs use one profile adapter. A custom message catalog sends single orange console notices with
durable at-most-one attempts. Legacy offline commands remain supported explicitly. See [guild runtime](guild-runtime.md).
Live-server/client acceptance is required on the deployed custom engine.

### 10.2.7.7 — Guild Activity Notifications

Online guild members receive named activity notices for recruitment settings, invitations, admission, succession,
and scheduling/cancelling dissolution. Durable intents and claims prevent normal duplicate announcements; no offline
backlog is kept. Ban enforcement also captures independent read-side guild refresh retries without reapplying bans.
See [guild activity notifications](guild-activity-notifications.md) for delivery guarantees and installation.

## Next milestones — agreed order

### 10.2.7.8 — Game Bridge Hardening and Observability (implemented)

Account/guild burst limits, notification coalescing/backlog bounds, fair priority classes, soft tick budgets and
numeric telemetry are available. External-ban scanning remains opt-in. Production-like load acceptance remains
operational work; a time budget cannot interrupt an active SQL call. See [workload protection](game-bridge-hardening.md).

### 10.2.7.8.1 — Game Bridge Metrics History & Charts (implemented)

LAAC collects deduplicated source reports on a configurable schedule, retains local history and displays four
permission-protected charts with UTC ranges, preserved peaks and missing-data gaps. Source publication and optional
console reporting have separate intervals. See [monitoring](game-bridge-monitoring.md#history-and-charts).

### Guild Wars — LAAC agreements and bridge contracts

Preset proposals, unilateral notices, peace/surrender, immutable rules, admin decisions, K/D display and gated
start/end contracts are implemented. Stake hooks are prepared but accept no real assets. See [war rules](guild-wars.md).

### 10.2.7.10 — Guild Wars Lua/TFS execution

Runtime artifacts implement start/end, online opponent refresh, exact frag/time enforcement, war-aware dissolution
and in-game notifications. Operator installation and live validation are required before activation.
Install the [required death hook](guild-war-death-hook.md) and run the
[guild war acceptance checks](functional-testing.md#guild-war-agreements-and-runtime). Item/gold war stakes remain an unprioritized future idea,
not a planned milestone; existing hooks are preparation only.

### 10.2.7.11 — Durable Engine Operations & Bank Escrow (pre-milestone)

Generic `Game.executeOperation` / `Game.getOperationResult` native dispatch, versioned bank reserve/release/capture
handlers, immutable receipts, escrow ownership and player-save transaction integration. Operator-applied patches
target TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6; no new driver profile or
house-auction capability is enabled. See [engine operations](engine-operations.md) for installation, recovery rules,
limits and required full-build/live validation.

### 10.2.8 — Houses Foundation & Read-Only Catalog (implemented)

The profile for TFS 1.5 downgrade by Nekiro (8.60) supports read-only catalog synchronization, public listings
and house details, account and character ownership links, and audited admin classification. No XML import is
required; the native database supplies catalog metadata. Primary auctions and durable runtime settlement are the
explicitly separated completion stage below.

Snapshots support dry runs, independent scheduling and failure-safe missing-source handling. The public UI includes
catalog/details, town/type/status filters, price/size/rent sorting and pagination; account and character ownership
links use the local publication. Admin classification is preserved across synchronization and audited.

### 10.2.8.1 — Primary House Auctions & Runtime Settlement (implemented; operator activation required)

This stage completes the original 10.2.8 purchase scope. It is not player resale (10.2.9) or rent/repossessions
(10.2.10). Source-confirmed reserve/increase/refund/purchase handlers, native ownership settlement, scheduled
recovery, bidding/account/admin UI and capability gating are implemented. Activation requires the matching native
house patch, financial SQL, Lua handler and exclusive market handoff. See the
[installation guide](../integrations/tfs/patches/house-auctions/README.md) and [primary auction rules](houses.md#primary-auctions-and-bidding-rules).

- Separate public-module visibility from synchronization. In `read` mode, TFS owns all gameplay operations;
  hide write UI and reject backend writes. In `read_write` mode, LAAC manages supported operations through the
  bridge. Guard mode changes while funds or operations remain unsettled.
- Profile-specific ownership contracts distinguish character ownership, guild ownership and an optional
  character representative. The implementation targets TFS 1.5 downgrade by Nekiro (8.60). TFS 1.8 has no driver
  profile for this feature. Preserve local house/guild-house classification across sync where the source has no
  native type.
- Primary-market auctions with configurable duration, level and premium requirements. JSON pricing defines a global
  price per sqm and town overrides; freeze running-auction terms. Enforce character/account ownership limits,
  configurable shared/separate guild-house caps and reservations for highest bidders.
- Bank-funded bids, configurable increments, optional anti-sniping, no same-account self-bidding, safe escrow/refunds
  and revalidated eligibility at settlement. Start a free-house auction on its first valid bid; confirm ownership
  changes in the running engine without disconnecting players.
- Ship profile-specific, copy/replace/remove installation instructions for replacing competing native purchase,
  sale, startup-auction and rent paths. Document the supported rent handoff before enabling write mode.

### 10.2.9 — Player House Sales & Guild House Lifecycle (implementation requires live acceptance)

- Player listings have a seller-defined minimum and optional Buy Now. Owners can edit or cancel before a
  confirmed leading bid. A new listing uses a slot in the account and, where applicable, guild listing limits.
  Guild sales require approval of the current revision. Buy Now closes at a confirmed bid at or above its price.
- Settlement atomically records the buyer and seller balances, ownership and item relocation. Other bidders
  receive confirmed refunds separately. LAAC records the primary purchase and current acquisition prices
  when known. A completed sale clears access lists and moves goods to the seller's depot or inbox.
- Leadership changes preserve guild ownership, contents and active sales. A guild with a house cannot dissolve
  through LAAC. External deletion holds the house for operator review before it can return to market. See the
  [guild-house dissolution rules](guild-leadership-and-deletion.md#guild-houses-and-dissolution).
- Character deletion checks ownership in write mode, active listings and unresolved house reservations. Source
  ownership changes invalidate stale sales and schedule confirmed refunds.
- The admin panel provides ownership history and permission-controlled approval and cancellation. Email
  and in-game notices follow publication and settlement, with configurable administrator approval alerts.

### 10.2.9.1 — Admin Character Actions & Operation Journals (implemented, live acceptance pending)

- Let authorized admins issue character name strikes, suspend the linked LAAC account pending a confirmed
  rename, and optionally disconnect the affected character. Use the shared game login restriction reader.
- Add an authorized **Teleport to temple** action to the shared character menus for writable runtime integrations.
- Standardize bridge command columns across admin journals. Add a house-specific operation journal, owner names
  and owner-name search to the house administration views.
- Let the current guild leader rename the guild, with a configurable cooldown per guild.
- Let authorized admins require a guild rename and put the guild in read-only mode in LAAC until TFS
  confirms the replacement name.
- Let verified “This was not me” reports apply an optional security hold with the same game login restriction reader.
- Show game account premium status in the **Identity** section of **My Account**.

See the [character operation journal](admin.md#character-operation-journal).

### 10.2.9.2 — Runtime Guild Creation (implemented, live acceptance pending)

- Let an eligible founder create a guild while logged in to TFS in runtime mode and notify them in game.
- Create the guild, default ranks and founder membership atomically. Confirm the TFS memory refresh before
  reporting success, and resume incomplete operations using the original bridge command.
- Keep the offline founder requirement in legacy mode. See [guild creation requirements](guilds.md#creation-and-requirements).

### 10.2.10 — House Rent, Eligibility & Repossession (implemented, live acceptance pending)

- Make rent collection opt-in in read_write mode. Verify that native rent is disabled before submitting bridge
  debits. Set the billing interval, retry interval, retry and warning limits, and grace periods independently.
  Accept explicit time units such as 30d, 2h and 5m. Keep amounts and deadlines frozen for existing bills.
- Add audited LAAC rent overrides per house, with an empty override inheriting the source rate and zero waiving
  rent. Add bulk assignment by gold per sqm, optionally scoped by town, with dry-run and an explicit force flag.
- Track arrears and block voluntary sales while rent is overdue. Allow the owner to pay before protection ends and
  reconcile timely payment attempts before ending ownership. After confirmed insufficient-funds attempts reach the
  configured limit and protection ends, return private houses directly to the primary market after TFS confirms
  the ownership change and item relocation. Keep the post-default disposition policy replaceable independently
  of billing and use the native item handling for confirmed ownership changes.
- Apply configurable ongoing premium eligibility to private houses independently of purchase eligibility and rent.
  Confirm loss of premium at the source, show the protection deadline and recheck before ending ownership.
  Permanent account bans have their own configurable protection period. Lifting or shortening a permanent ban
  cancels that cause; temporary bans do not affect ownership. Apply both rules in write mode.
- Use the current confirmed guild leader's bank for guild house rent. Keep a payer hook for a future guild bank.
  Route unresolved guild house rent to administrator review. A leader losing premium does not trigger
  repossession of the guild house. Preserve guild ownership during succession and require administrator review
  when there is no eligible successor.
- Enforce temporary in-game access restrictions on houses under **Market hold**, including orphaned guild
  houses. When TFS detects a new hold, move players already inside, including the owner, to the house exit,
  with their town temple as a fallback. Route players logging in inside the house to the same destinations.
- Load active holds at TFS startup and refresh the in-memory state when holds change in the source,
  including changes made outside LAAC. Check the in-memory hold in the native house-entry path so movement
  requires no database query. Allow entry for authorized in-game inspectors. Preserve ownership, contents
  and access lists during the hold. Restore normal access rules after the operator releases it.
- Show rent and owner-only due dates in My Houses and on house details. Show aggregated arrears and premium
  warnings above Identity and Security. Notify online payers of payments and insufficient funds in game.
  Send configurable, deduplicated emails for confirmed insufficient funds to the linked verified LAAC address.
- Add admin rent status and a per-house billing journal with all attempts, their historical payer and copyable
  bridge command ID. Link the command to its journal for admins with the corresponding permission.
- Maintain the [player guide](house-rent-player-guide.md). Verify its rules, warnings and payment examples
  against the implemented workflows before publishing the milestone.

All Houses stages include authorization, concurrency/downtime/retry tests, mobile UX and maintained
configuration/integration documentation. Read mode never runs LAAC rent collection or repossession.
Custom guild rank-definition management is deferred with low priority; it is not a prerequisite for these milestones.

### 10.3 — Downloads & Versioned Releases

1. A permanent `/downloads` CMS Page that an admin can hide, with a single resource library block that the editor
   can enable, disable, and move within the page body. The library shows versioned files, release notes, sizes,
   and SHA-256 checksums for resources with stable keys.
2. Private draft/scheduled releases, editable before publication, with scheduled UTC publication and admin preview.
   Unpublished files and metadata must remain inaccessible through direct download URLs and public APIs.
3. Stable JSON endpoints for a resource's latest published release and a specific published version, plus an optional
   aggregate manifest for future game-client updaters,
   including version, release identity, download URL, size and checksum; use cache validation and rate limiting.

Published descriptions/metadata remain editable; replacing file contents requires a new version. Support withdrawal
and selecting an earlier published release as current, with audit. Separate CMS-page visibility from resource/API
availability so hiding the page does not unintentionally break updaters. The updater itself is outside this scope.
Upload executable packages and ZIP, RAR, and TAR archives through the admin panel. Use a configurable per-file
limit, initially planned at 1 GiB, and a dedicated permission checked for upload and file replacement.
See [Downloads and versioned releases](downloads.md) for the CMS workflow, API and deployment contract.

### 10.4-pre — Tables in Content Editors

CMS Pages, News and Changelog support inserting and editing tables in the Body editor, with sanitized HTML and
themed horizontal scrolling in previews and on the public portal. See [content editing](content.md#html-source-policy).

### 10.4 — Public Navigation Builder & Sidebar Panels (implemented)

The navigation editor manages **Topbar**, **Left sidebar**, **Right sidebar** and **Footer**, including default links,
localized sections and custom panels beneath **Account** and **Server**. Adding a link preserves the rest of the region.
The saved configuration drives the placement preview and both desktop and mobile navigation. See
[public navigation](content.md#public-navigation).

### 10.5 — Public Image Gallery & Sidebar Preview (implemented)

The public gallery shows published Media Albums and explicitly selected photos. Private gallery uploads use access
checks on their image URLs. Separate settings control the localized catalog and optional **Gallery** panel.
The panel shows one selected album below **Server** on desktop and below the main content on mobile. See the
[gallery workflow and configuration](content.md#public-gallery).

### 10.6 — Database-backed Configuration & Admin Settings (implemented)

- Resolve runtime settings from database overrides, explicit deployment values and versioned LAAC defaults, in that order.
  The admin page shows each setting's source and provides separate actions for deployment inheritance and LAAC defaults.
- Group fields in collapsible feature sections with descriptions, dependencies and notices for critical changes.
  Protect secret overrides and deployment drafts with an environment-specific encryption key. Apply deployment-only
  drafts through a candidate environment file.
- Validate and audit changes, confirm batches that include sensitive settings or deployment overrides, and support previewed CSV
  imports and exports of raw database overrides. The same application services support both Filament and future console commands.
- Refresh application settings and affected navigation on save or on demand. Requests, queue jobs and scheduler runs use the
  current settings. Laravel's `config:cache` remains the deployment configuration cache. Existing frozen terms retain their values.
- Use shared duration and size parsers for settings. Accept explicit units such as `30d`, `5m`, `5MiB` and `100MB`.
  See [Application settings](settings.md) for deployment and recovery.

### 10.7 — Theme Design Tokens & Reusable UI (implemented)

1. The [public theme audit](theme-audit/README.md) records the Blade inventory and the consolidation decisions.
2. The public shell, pages and Livewire views use shared Tailwind/CSS tokens and styles for actions, fields, navigation,
   panels, tables, pagination, status messages and overlays.

The [theme system](theme-system.md) documents the Vite assets, selection and fallback behavior, and child themes.

### 10.8 — Optional Changelog & Public Content Polish (implemented)

The [Public Changelog](content.md#public-changelog) setting controls localized archive and entry routes, menu
links and sitemap inclusion. The editorial workflow and signed previews remain available while public access is
disabled. The homepage shows News, and the shared header and public archives use reader-facing copy and localized
interface text in English, Polish and Brazilian Portuguese.

### 10.9 — Harbor Public Theme (implemented)

[Harbor](theme-system.md#harbor) provides a blue header, light content panels, and a two-column desktop layout.
The public menu renders configured navigation groups as top-bar dropdowns. The shared gallery preview sits below
the homepage content, and Account and Server use the right column. Harbor inherits the public views and Livewire
features from Main.

### 10.10 — Private House Resale Listing Fee (implemented)

The optional listing fee charges a fixed gold amount or a rate per sqm on new private house resale
listings. TFS reserves and captures the fee before publication. LAAC records the outcome and reconciles
returns for unpublished listings. [Private house listing fee](houses.md#private-house-listing-fee)

### 10.11 — Item Shop (implemented)

The optional [Item Shop](item-shop.md) has a point ledger, an admin-managed catalog and source-confirmed
fulfillment for game rewards. Item and bundle orders go to the recipient's town depot.
The [standalone delivery pilot](../integrations/tfs/standalone-parcel/README.md) also supports single-item parcels
on stock TFS 1.5 downgrade by Nekiro (8.60) for both online and offline recipients.

### 10.12 — Stripe Checkout for Shop Points

[Point payments](stripe-point-payments.md) include a pack catalog, hosted Stripe Checkout, verified webhooks,
server-side reconciliation and a point ledger for credits and reversals. The admin panel separates Sandbox
and Live transactions and displays the event history and point purchase statistics.

## Planned Extension Milestone

### 11 — LAAC Extensions

Enable operator-managed Composer extensions with a separate activation step, ordered interceptors, contract
preferences, business event listeners, and theme-aware Blade, CSS and JavaScript contributions. Validate the
interception engine in LAAC and publish reference packages and guides for operators and authors.
[Milestone 11 implementation plan](milestone-11-plan.md)

## Future Features — Commerce

### Player Item Marketplace

- Consider a later opt-in auction marketplace where players list existing in-game items and bid in game gold.
- Require source-confirmed custody of the actual item or stack before publication. Record its identity, quantity
  and attributes, reserve bids and settle item delivery and gold ownership through durable game operations.
- Define cancellation, expiry, item return and refund behavior before activating write mode. Reuse bridge
  receipts and reconciliation patterns from [house auctions](houses.md) and [engine operations](engine-operations.md).

## Future Infrastructure Research — Object Storage

Evaluate Amazon S3 alternatives for two independent deployment needs:

- durable media-file storage used by the LAAC media library;
- protected database-backup storage, which may require a different provider, bucket, credentials, retention policy,
  and access boundary than public media.

The comparison should cover S3-compatible Laravel integration, hosted and self-hosted options, pricing and egress,
durability, regions, encryption, versioning, lifecycle/retention rules, object locking or immutability for backups,
backup restore procedures, and the operational cost of running the service.

Research starting point:
[Amazon S3 alternatives](https://www.digitalocean.com/resources/articles/amazon-s3-alternatives).

## Technical Debt TODO — Context-specific ViewModels

Coordinate presentation helpers under each owning context's `App\Application\<Context>\ViewModels` namespace.
This is a refactor task without a scheduled milestone; keep existing classes in place until their callers/tests can
be migrated together. Candidates found in the current code:

- `GameHouse\Auctions\HouseAuctionLabels` — auction, hold, refusal and bid-history display labels.
- `GameHouse\HousePrice` — extract only formatted-price presentation into a ViewModel; retain monetary computation
  and SQL price sorting in dedicated application/query services.
- `GameHouse\HouseQueries` — separate town/type/status/price presentation from scoped queries and pagination.
- `GameHouse\ReadHouseOwnership` — consider an owner-name/link ViewModel while keeping ownership/privacy queries
  in the application reader.

Do not move authorization, database access, exact-price arithmetic or side effects into ViewModels. Preserve English
presentation labels with PL/BR translations, driver scope, privacy and existing public/admin behavior.
