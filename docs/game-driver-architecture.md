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

Drivers return LAAC-owned DTOs. Application code and future public pages do not consume engine rows, table names, or
driver-specific models. Character and online DTOs carry stable external identifiers plus normalized scalar values.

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
4. reads bounded batches and writes them into a staging projection;
5. atomically publishes the projection, checkpoint, and completed run state on the `app` connection;
6. keeps the previously published view and checkpoint when a batch fails.

`game_sync_runs` records outcomes and bounded counters. `game_sync_checkpoints` stores the last successful cursor per
server, driver, profile, and dataset. Neither table stores credentials or raw engine rows.

A delta run refuses a checkpoint created by another driver or profile. After changing either setting, operators must
complete a bulk character synchronization before enabling delta mode so an engine-specific cursor is never interpreted
by an incompatible mapper.

The core intentionally ships null character projection writers until milestone 10.2 adds real LAAC read models.
Account provisioning in 10.0 does not imply that character data is already visible.

## Scheduling and Operations

Bulk, delta, and online schedules are independent:

```dotenv
GAME_CHARACTER_BULK_SYNC_ENABLED=false
GAME_CHARACTER_BULK_SYNC_SCHEDULE="0 4 * * *"
GAME_CHARACTER_DELTA_SYNC_ENABLED=false
GAME_CHARACTER_DELTA_SYNC_SCHEDULE="*/5 * * * *"
GAME_ONLINE_SYNC_ENABLED=false
GAME_ONLINE_SYNC_SCHEDULE="* * * * *"
```

Manual diagnostics and synchronization entry points are:

```bash
bin/artisan game:driver:status
bin/artisan game:driver:schema-check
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
