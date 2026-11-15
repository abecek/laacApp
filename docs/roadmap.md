# Near-Term Roadmap

This roadmap separates the delivered baseline from upcoming work. Future scope can change after schema inventory
and design review. The application targets one game world; multi-world is outside the current roadmap.

Operator-facing non-secret settings currently supplied through `.env` and Laravel configuration are intended to move
to database-backed settings editable in the admin panel in a separate future milestone. Keep configuration access
behind application services so that changing storage does not spread environment reads through business logic.
Credentials and secrets remain in `.env`; this future settings milestone does not move them into the admin database.

## Delivered Baseline

### 10.2.3 — Character Highscores

The public character eligibility boundary also governs the paginated level ranking. It uses hidden experience and
stable character fields only as tie-breakers, supports driver-resolved vocation groups and 25/50/100-row pages, and
reads exclusively from the indexed application read model. The single-world UI exposes no redundant world selector
or URL parameter. Filtered and paginated variants remain noindex while the base localized route is canonical.

### 10.2.3.1 — TFS Character Profile Decoupling

Explicit package contracts define character schema semantics and public vocation presentation. The generic
bulk reader no longer depends on the Nekiro implementation, and each resolved Nekiro driver receives a fresh,
profile-scoped schema, vocation catalog, public-vocation policy, and reader graph. This prevents one profile's cached
XML or aliases from leaking into another resolved driver while preserving the current single-world runtime behavior.
Nekiro implementations live under `packages/laac/tfs-game-driver/src/Profiles/Nekiro`.

### 10.2.3.2 — Project Architecture Graph Report

The checked-in Graphify report records a point-in-time map of source and documentation relationships, with generated
Filament assets excluded. It is an analysis artifact, not a live specification; source code and maintained reference
documentation take precedence when the report diverges after later edits.

### 10.2.4 — Online Character Snapshots

Nekiro captures online membership through one bounded source query and publishes it atomically into local tables.
The localized public list has 25/50/100-row pagination, shared character eligibility, stale-data warnings, and profile
status only for fresh compatible snapshots. Source failures preserve the previous list, while successful empty reads
publish zero membership. The command supports dry-run validation without persistence; online scheduling is opt-in.
Regression coverage includes transaction rollback, duplicate/cursor checks, locking, and a disposable MariaDB MEMORY
source test. Multi-world remains outside scope.

### 10.2.4.1 — Skill Highscores

Highscores expose driver/profile-declared categories, descending skill rankings, vocation filtering, and 25/50/100-row
pagination within a global default top-200 ceiling applied after filtering. Nekiro bulk synchronization publishes
normalized skills atomically with characters, preserves exact progress tie-breakers, and accepts values below ten.
The TFS package shares its standard catalog while profiles own source mappings. Trusted custom-profile registration
supports additional skills without modifying the official package. See [Highscores](highscores.md) for configuration,
publication semantics, and extension examples.

### 10.2.5 — Character Death History

Nekiro publishes separate global and per-character history windows in one atomic death snapshot. Public lists and
profiles apply local visibility rules without querying the game database. The schedule defaults to every five minutes
on supported profiles; limits and scheduling are configurable. See [Character Death History](deaths.md).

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
The [implementation plan](milestone-10-2-7-10-plan.md) includes the required death hook, immutable terminal-result
races and tests with both/either/neither guild online. Item/gold war stakes remain an unprioritized future idea,
not a planned milestone; existing hooks are preparation only.

### Houses (planned, after Guild Wars Runtime)

1. Driver-owned house synchronization, public catalog/details, filters/pagination and character/My Account links.
2. First-hand purchase and auctions, with configurable eligibility, engine-confirmed ownership and safe money handling.
3. Player-to-player sales/transfers and owner management. Define item/access handling and recovery before runtime writes.

Guild-house behavior during dissolution must be resolved when supporting that ownership model; see the
[existing TODO](guild-leadership-and-deletion.md#todo--guild-houses-when-a-guild-is-dissolved).
Custom guild rank-definition management is deferred with low priority; it is not a prerequisite for these milestones.

### Downloads and Versioned Releases (planned, after Houses)

1. An admin-toggleable Download page using the existing CMS editor, with an embedded resource library, stable
   resource keys, versioned files, release notes, sizes and SHA-256 checksums.
2. Private draft/scheduled releases, editable before publication, with scheduled UTC publication and admin preview.
   Unpublished files and metadata must remain inaccessible through direct download URLs and public APIs.
3. A stable per-resource latest-release JSON endpoint and optional aggregate manifest for future game-client updaters,
   including version, release identity, download URL, size and checksum; use cache validation and rate limiting.

Published descriptions/metadata remain editable; replacing file contents requires a new version. Support withdrawal
and selecting an earlier published release as current, with audit. Separate CMS-page visibility from resource/API
availability so hiding the page does not unintentionally break updaters. The updater itself is outside this scope.
Proposed delivery split: CMS/library/manual publishing, then scheduled releases and the version API.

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
