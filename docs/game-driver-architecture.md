# Game Driver Architecture

Character creation is exposed by `GameCharacterCreatorInterface` and `characters.create`. The profile for
TFS 1.5 downgrade by Nekiro (8.60) supports trusted database samples and private JSON templates through
replaceable package/profile contracts. A durable LAAC journal separates confirmed source creation from
account-scoped publication and prevents blind retries after unknown commits. `public_visible` is LAAC-owned and
survives source upserts; profile defaults are applied only once. See [Character creation](character-creation.md)
for configuration, boundaries, source schema assumptions and recovery.

LAAC separates database transport from game-engine integration. `GameDatabase` configures and tests the direct or SSH-
forwarded connection. `GameDriver` understands a supported schema, maps engine rows to canonical LAAC data, and declares
only the operations that it can perform safely.

## Driver Selection

`GAME_DRIVER` contains a stable registry key such as `tfs`. It never contains a PHP class name. Composer packages add
drivers through a service provider and `GameDriverRegistry`; the application resolves the configured key only after all
providers have registered their implementations.

The default `null` driver has no capabilities and never opens the game connection. This keeps a portal-only installation
valid and makes an absent integration explicit.

Each driver exposes a `GameDriverDescriptor` with:

- a stable key and human-readable name;
- the Composer package name, or `built-in` for a core implementation;
- the LAAC driver API version it implements;
- the selected schema profile;
- an exact set of capabilities.

LAAC validates the API version and verifies that every declared read or account-write capability has its matching PHP
interface. A driver cannot gain capabilities from environment input or advertise an operation that its class does not
implement.

## Canonical Data Boundary

Drivers return LAAC-owned DTOs. Application services and public pages do not consume engine rows, table names, or
driver-specific models. Character and online DTOs carry stable external identifiers plus normalized scalar values.

The published `game_characters` model stores the source account identifier but deliberately has no required LAAC
`user_id`. A character remains synchronizable when its account is linked, awaiting reconstruction, excluded as
privileged, conflicting, or not imported into LAAC. Ownership remains a separate account-link concern. Public
eligibility uses source availability and the character-level staff flag; account links, LAAC user status, and
reconstruction state do not decide whether ordinary game-owned character data is public.

Batch readers use opaque, bounded cursors. A driver owns cursor encoding, but cursors must not contain credentials or
unbounded source data. A driver must return a new cursor while more data remains and a terminal batch when complete.

Available read contracts are:

- character bulk synchronization;
- character delta synchronization for schemas with a reliable change cursor;
- online-character snapshots;
- death-history snapshots with overlapping global and per-character windows.

Available account contracts are lookup, bounded bulk read, create, email change, and password change. Core owns their
synchronous workflow, link, journal, and reconciliation; a package owns only the engine-specific transaction,
validation, hashing, and SQL. See [Game account integration](game-account-integration.md).

Account contracts live in `app/Domain/GameAccount` while dataset readers live in
`app/Application/GameDriver/Contracts`. The split is deliberate: dataset readers depend on
application-layer batch and cursor DTOs, whereas the domain layer depends on nothing. `accounts.read.bulk` is
therefore a domain contract with its own `GameAccountCursorData` rather than a reuse of the synchronization
cursor. A bulk account read is also not a projection dataset: it feeds operator-driven import, so it has no
run record, no checkpoint, and no publication step.

Declaring delta support is optional. Drivers for schemas without a reliable update marker must use scheduled bulk
reconciliation instead of pretending that a primary-key cursor detects updates.

## Synchronization Lifecycle

The application owns orchestration and projections. Drivers only inspect/read the game database and map source records.
For character synchronization, LAAC:

1. resolves and validates the active driver;
2. acquires a dataset lock;
3. creates a durable run record in the application database;
4. reads bounded batches and writes them into run-scoped `game_character_sync_staging_rows`;
5. atomically publishes the projection, checkpoint, and completed run state on the `app` connection;
6. keeps the previously published view and checkpoint when a batch fails.

`game_sync_runs` records outcomes and bounded counters. `game_sync_checkpoints` stores the last successful cursor per
server, driver, profile, and dataset. Neither table stores credentials or raw engine rows.

A delta run refuses a checkpoint created by another driver or profile. After changing either setting, operators must
complete a bulk character synchronization before enabling delta mode so an engine-specific cursor is never interpreted
by an incompatible mapper.

The database character projection publishes into `game_characters`. A successful bulk sweep upserts current rows,
clears a previous missing marker when a character reappears, and sets `source_missing_at` on published rows absent from
the complete source sweep. A failed sweep deletes only its own staging rows and leaves both the previous publication
and checkpoint unchanged. Delta publication never infers absence from a partial dataset.

The TFS package declares `characters.read.bulk` only for TFS 1.5 downgrade by Nekiro (8.60) (`nekiro-1.5-8.6`).
It pages by `players.id`, selects an explicit non-credential allowlist, maps zero login/logout timestamps to
`null`, and combines `deleted`, `deletion`, and `hide_char` into source visibility. Other TFS profiles keep
their account capabilities but do not claim character support until their schemas and semantics are inventoried.

The package's bulk reader depends only on character-schema and public-vocation contracts. The profile implementation
under `packages/laac/tfs-game-driver/src/Profiles/Nekiro` owns its columns, visibility rules, group privilege boundary,
sex mapping, and vocation presentation policy. Driver resolution builds a fresh object graph from
`game-vocations.profiles.<profile>` rather than sharing a global vocation
catalog, so cached XML and aliases remain isolated between resolved profile instances. This isolation does not provide
multi-world runtime support; multi-world remains outside the current scope.

## Online Snapshots

The profile for TFS 1.5 downgrade by Nekiro (8.60) declares `online.read.snapshot`. The reader makes a single
bounded query joining `players_online` to the approved `players` columns and serves the captured result in
application batches. This avoids changing membership between batch reads of the non-transactional MEMORY table.
A new run captures a new result; no cross-run reader cache or game transaction is used. Source rows are mapped
through the same character mapper as bulk reads.

`GameOnlineSnapshotConsumer` validates character DTOs, batch bounds, duplicate IDs across batches, cursor progress,
and the total configured ceiling. Normal and dry-run orchestration share this validation under the online dataset
lock. Dry runs create no runs, staging rows, checkpoints, or published changes.

`DatabaseGameOnlineProjectionWriter` stages rows in `game_online_sync_staging_rows`. After all batches succeed, an
app transaction replaces the current server's `game_online_characters`, advances its checkpoint, and completes the
run. Publication stores membership, UTC observation time, source visibility/staff flags, and the publishing run ID;
names, professions, and levels remain in `game_characters`. An empty successful snapshot clears membership. A failed
read or commit preserves the previous publication/checkpoint and removes only the failed run's staging rows.
Failure counters preserve batches already read. Logging failures cannot change committed run outcomes.

The public `/characters/online` page joins online membership to `PublicCharacterEligibility`, restricts records to the
configured driver/profile and checkpoint run, and also applies the snapshot's visibility/staff flags. It performs only
app queries, within an app read transaction; deployments should retain MariaDB's REPEATABLE READ isolation so metadata,
count, and page rows share one read view. Ordinary characters on privileged or unreconstructed accounts stay eligible.
Characters absent from the bulk character projection are omitted until a successful bulk sync imports them.

The checkpoint and completed run distinguish unavailable data from a successful empty list. Freshness is measured
conservatively from the run's UTC start, including empty snapshots; a slow capture cannot make old observations look
fresh merely by completing late. A changed driver/profile hides incompatible snapshots. Stale lists remain visible
with a separate freshness warning and the same count label. Profiles display online/offline only while the snapshot is
fresh. The header links to the online list and shows the count from the last compatible snapshot, even when stale.
It shows a dash when no compatible snapshot exists and zero for a successful empty list. These are observed states,
not a live connection to the game server or a server-uptime probe.

Online pagination defaults to 50 with 25/50/100 options. The base localized route is indexable and seeded for SEO;
query variants are noindex. There is no world URL segment, world selector, or public game-database access.

Successful online syncs record the public count in `game_online_samples` in the same app transaction as publication.
Samples contain only the count, observation time, and sync scope; they are pruned after 30 days on successful sync.
Failed runs, dry runs, and demo data do not add samples. Set `GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_CHART_ENABLED=true` to show the last
24 hours above the online list. The chart reads only local history and averages successful counts in UTC
15-minute buckets. Missing buckets remain blank and an observed zero is marked at the baseline. The display flag
defaults to false and does not stop collection. Older snapshots are not backfilled.

## Public Character Reads

The public character catalog reads published projections from the app database. It never opens the game
connection. Search is a literal, normalized name-prefix query bounded to 20 results per page by default. The composite
`server_key`, source-availability, and normalized-name index keeps the query selective for the expected tens of
thousands of rows without a separate search engine.

Search and detail pages share one fail-closed eligibility query. A character must remain source-visible, belong
to the configured default public world, and not be a privileged staff character. Account links, LAAC user
status, and reconstruction state do not decide whether game-owned character data is public. The profile for
TFS 1.5 downgrade by Nekiro (8.60) declares `players.group_id` values 1, 2, and 3 as public; every other group
fails closed as staff.

The reader also normalizes `players.sex` value `0` to `female` and `1` to `male`. A zero login timestamp becomes
`null` in the read model and is presented publicly as "never logged in" rather than as unknown data.

The character profile places current status, level, and vocation in its heading, followed by details, skills,
and recent deaths. Skills come from `app.game_character_skills` in the compatible profile's catalog order.
Only observed values are shown, including zero. Rank filters, the highscore cap, and raw skill progress do not
affect the profile. The layout puts character content before sidebars on small screens.

Guild membership links and rank labels come from the separate local guild read model. House fields remain
unavailable. The profile header also accepts an approved public role label and a confirmed game-account ban
indicator. Both stay hidden without published data. Tutor promotions in TFS 1.5 downgrade by Nekiro (8.60)
change `accounts.type`, not `players.group_id`; group IDs still control public character eligibility. An account
ban is not the same as an IP ban, a name lock, or a LAAC portal ban. Account roles are not synchronized. Account
bans use the independent `account_bans` snapshot and optional profile indicator; LAAC-origin and verified linked
external bans own a guarded portal block. Private owner-facing details remain separate from public profile data.
See [Game Account Bans](bans.md). Outfit and equipment slots are independently gated by
`GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_OUTFITS` and `GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_EQUIPMENT`. Both
default to false. Enabled sections without data show an unavailable message. Enabling them does not start
synchronization; there is no outfit, equipment or house data provider yet. For this profile, the package
resolves numeric `players.vocation` values through the deployment-owned private `vocations.xml`. The read model
retains the source key, a public name, and the transitive `fromvoc` root used as the public filter group. This
supports classic promotions, additional base vocations such as Monk, and arbitrary custom IDs without assuming a
fixed vocation count or identifier interval.

The operator must provide that file at
`storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/vocations.xml`; `vocations_original.xml` is a reference only.
Vocation `0` is accepted like every other XML-defined vocation, allowing Rookgaard characters to remain visible and
filterable. Optional `TFS_PUBLIC_VOCATION_ALIASES` mappings handle engine-only technical forms without hardcoding one
OTS's IDs in the open-source package. Public requests consume only published snapshots and never parse XML. Replacing
the XML or changing aliases requires a complete bulk synchronization.

Public highscores use the same eligibility boundary and application projection. The level ranking orders by level,
then hidden experience, normalized name, and external ID. It supports XML-derived vocation-group filters and bounded
25/50/100-row pagination through indexes scoped by server, visibility, privilege, and source availability. Skill
rankings join normalized `game_character_skills` and use only fixed value/progress sort columns. A shared catalog
registry supplies metadata without resolving source drivers. Profile factories and source mappings remain in the
TFS package. A global top-200 default applies after filtering and caps paginator totals and row fetches.
See [Highscores](highscores.md) for exact publication semantics, configuration, and custom profile registration.

The `PublicGameWorldRegistry` internally maps the single public world to `GAME_SERVER_KEY`. The public URL stays
`/characters/{characterName}` without a world segment or query parameter. Only one runtime source is supported;
multi-world routing, connection resolution, and workflows are outside current scope.

## Guild integration boundary

Guild/war snapshot readers, creation and current actor authority are profile capabilities behind application/package
contracts. Independent datasets/locks publish source-owned data without overwriting LAAC presentation or recruitment.
`GameBridgeProviderInterface` supplies optional command transport; the application bus owns durable envelopes/results
and versioned local consumers. Profile SQL/Lua handlers own source tables, role mappings and atomic mutations.
Admission and member operations share local target reservations. See [the bus](../integrations/tfs/README.md) for
protocol/extension rules and [guilds](guilds.md) for supported workflows.

## Scheduling and Operations

Bulk, delta, online, and death schedules are independent:

These are core configuration entry points, not a declaration that every dataset is supported by the selected
driver. The profile for TFS 1.5 downgrade by Nekiro (8.60) supports character bulk reads and online/death
snapshots. Delta reads remain unsupported; leave the delta schedule disabled for that profile. Online scheduling
is disabled by default until the operator checks the source schema and completes a manual snapshot. Death
scheduling is enabled by default for profiles declaring the death reader. See [Death History](deaths.md).

```dotenv
GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_ENABLED=false
GAME_WORLD_ADVANCED_CHARACTER_FULL_SYNC_SCHEDULE="0 * * * *"
GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_ENABLED=false
GAME_WORLD_ADVANCED_CHARACTER_DELTA_SYNC_SCHEDULE="*/5 * * * *"
GAME_WORLD_ADVANCED_ONLINE_SYNC_ENABLED=false
GAME_WORLD_ADVANCED_ONLINE_SYNC_SCHEDULE="* * * * *"
GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED=true
GAME_WORLD_ADVANCED_DEATHS_SYNC_SCHEDULE="*/5 * * * *"
```

Manual diagnostics and synchronization entry points are:

```bash
bin/artisan game:driver:status
bin/artisan game:driver:schema-check
bin/artisan game:sync:characters --mode=bulk --dry-run
bin/artisan game:sync:characters --mode=bulk
bin/artisan game:sync:characters --mode=delta
bin/artisan game:sync:online
bin/artisan game:sync:online --dry-run
bin/artisan game:sync:deaths
bin/artisan game:sync:deaths --dry-run
bin/artisan game:sync:status
```

The protected System Status page reports the selected driver, profile, API compatibility, and capabilities without
opening the game database. Schema inspection remains an explicit command so merely viewing the page cannot generate
remote database traffic.

See [Game driver development](game-driver-development.md) for package integration and
[Game data ownership](game-data-ownership.md) for source-of-truth decisions.
