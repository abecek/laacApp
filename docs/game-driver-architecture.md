# Game Driver Architecture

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
- online-character snapshots.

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
For every run, LAAC:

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

The official TFS package declares `characters.read.bulk` only for the verified `nekiro-1.5-8.6` profile. It pages by
`players.id`, selects an explicit non-credential allowlist, maps zero login/logout timestamps to `null`, and combines
`deleted`, `deletion`, and `hide_char` into source visibility. Other TFS profiles keep their account capabilities but
do not claim character support until their schemas and semantics are inventoried.

The package's bulk reader depends only on character-schema and public-vocation contracts. The concrete Nekiro profile
under `packages/laac/tfs-game-driver/src/Profiles/Nekiro` owns its columns, visibility rules, group privilege boundary,
sex mapping, and vocation presentation policy. Driver resolution builds a fresh object graph from
`game-vocations.profiles.<profile>` rather than sharing a global vocation
catalog, so cached XML and aliases remain isolated between resolved profile instances. This isolation does not provide
multi-world runtime support; multi-world remains outside the current scope.

## Public Character Reads

The public character catalog reads only the published `app.game_characters` projection. It never opens the game
connection. Search is a literal, normalized name-prefix query bounded to 20 results per page by default. The composite
`server_key`, source-availability, and normalized-name index keeps the query selective for the expected tens of
thousands of rows without a separate search engine.

Search and detail pages share one fail-closed eligibility query. A character must remain source-visible, belong to the
configured default public world, and not be a privileged staff character. Account links, LAAC user status, and
reconstruction state do not decide whether game-owned character data is public. The Nekiro package profile declares
`players.group_id` values 1, 2, and 3 as public; every other group fails closed as staff.

The Nekiro reader also normalizes `players.sex` value `0` to `female` and `1` to `male`. A zero login timestamp becomes
`null` in the read model and is presented publicly as "never logged in" rather than as unknown data.

For this profile, the package resolves numeric `players.vocation` values through the deployment-owned private
`vocations.xml`. The read model retains the source key, a public name, and the transitive `fromvoc` root used as the
public filter group. This supports classic promotions, additional base vocations such as Monk, and arbitrary custom
IDs without assuming a fixed vocation count or identifier interval.

The operator must provide that file at
`storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/vocations.xml`; `vocations_original.xml` is a reference only.
Vocation `0` is accepted like every other XML-defined vocation, allowing Rookgaard characters to remain visible and
filterable. Optional `TFS_PUBLIC_VOCATION_ALIASES` mappings handle engine-only technical forms without hardcoding one
OTS's IDs in the open-source package. Public requests consume only published snapshots and never parse XML. Replacing
the XML or changing aliases requires a complete bulk synchronization.

Public highscores use the same eligibility boundary and application projection. The level ranking orders by level,
then hidden experience, normalized name, and external ID. It supports XML-derived vocation-group filters and bounded
25/50/100-row pagination through indexes scoped by server, visibility, privilege, and source availability.

The `PublicGameWorldRegistry` internally maps the single public world to `GAME_SERVER_KEY`. The public URL stays
`/characters/{characterName}` without a world segment or query parameter. Only one runtime source is supported;
multi-world routing, connection resolution, and workflows are outside current scope.

## Scheduling and Operations

Bulk, delta, and online schedules are independent:

These are core configuration entry points, not a declaration that every dataset is supported by the selected driver.
The official Nekiro profile currently supports character bulk reads only. Delta reads are unsupported, and online
snapshots still use a core placeholder projection and have no Nekiro reader. Leave their schedules disabled until
those capabilities are implemented.

```dotenv
GAME_CHARACTER_BULK_SYNC_ENABLED=false
GAME_CHARACTER_BULK_SYNC_SCHEDULE="0 * * * *"
GAME_CHARACTER_DELTA_SYNC_ENABLED=false
GAME_CHARACTER_DELTA_SYNC_SCHEDULE="*/5 * * * *"
GAME_ONLINE_SYNC_ENABLED=false
GAME_ONLINE_SYNC_SCHEDULE="* * * * *"
```

Manual diagnostics and synchronization entry points are:

```bash
bin/artisan game:driver:status
bin/artisan game:driver:schema-check
bin/artisan game:sync:characters --mode=bulk --dry-run
bin/artisan game:sync:characters --mode=bulk
bin/artisan game:sync:characters --mode=delta
bin/artisan game:sync:online
bin/artisan game:sync:status
```

The protected System Status page reports the selected driver, profile, API compatibility, and capabilities without
opening the game database. Schema inspection remains an explicit command so merely viewing the page cannot generate
remote database traffic.

See [Game driver development](game-driver-development.md) for package integration and
[Game data ownership](game-data-ownership.md) for source-of-truth decisions.
