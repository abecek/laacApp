# Database Connections

The application uses one application connection and two least-privilege views of the game database.

Independent account-ban synchronization reads `account_bans` and verifies source identities through `game`.
Explicitly enabled moderation writes use the existing runtime connection and transactional `account_bans` /
`account_ban_history` tables. They require narrower grants than a database administrator. See
[Game Account Bans](bans.md#setup) for the exact privileges and the requirement that read/runtime connections address
the same authoritative database. Their local snapshot, ownership tokens, and operation journal live only in `app`.

## Application Database

Guild/rank/member/native-invite and war/kill snapshots also read through `game`, independently of public feature flags.
The legacy offline-founder writer uses the runtime connection for guild/rank/membership INSERTs. Runtime guild
creation sends a bridge command, and TFS owns the source transaction. Local presentation, avatars, recruitment and operation journals live exclusively on `app`.
See [Guilds](guilds.md) for grants, per-table read bounds and blocked runtime mutations.

The `app` connection stores Laravel application data such as users, sessions, queues, cache metadata, settings,
permissions, content, synchronization journals, and game read models. Character sweeps accumulate unpublished rows in
`game_character_sync_staging_rows`, then atomically merge them into `game_characters` on this connection.
Public character search also reads only this projection. Its server/availability/name composite index supports bounded
literal prefix queries; no public request reads the `game` connection.

Local defaults:

```dotenv
DB_CONNECTION=app
APP_DB_CONNECTION=mariadb
APP_DB_HOST=app-db
APP_DB_PORT=3306
APP_DB_DATABASE=laac
APP_DB_USERNAME=laac
APP_DB_PASSWORD=laac
```

Laravel migrations must target this connection.

## Read-Only Game Database

The `game` connection points to the engine database and is used for schema inspection, lookup, and read
synchronization. Give it only `SELECT`. Normal Laravel migrations must not manage the game database.

For TFS 1.5 downgrade by Nekiro (8.60) (`nekiro-1.5-8.6`), the driver reads allowlisted identity and statistics
fields from `players` and account identity fields from `accounts`. It does not read player blobs, IP addresses,
credentials, comments, or storage tables.

Local defaults:

```dotenv
GAME_DB_CONNECTION=mariadb
GAME_DB_TRANSPORT=direct
GAME_DB_HOST=game-db
GAME_DB_PORT=3306
GAME_DB_DATABASE=tfs
GAME_DB_USERNAME=tfs
GAME_DB_PASSWORD=tfs
```

## Runtime Game-Account Connection

`game_runtime` uses the same database, host, port, and direct/SSH transport but authenticates with a separate database
identity:

```dotenv
GAME_DB_RUNTIME_USERNAME=laac_game_runtime
GAME_DB_RUNTIME_PASSWORD=replace-me
```

It keeps write access scoped to the runtime connection. The account integration uses `SELECT`, `INSERT`, and `UPDATE`
on `accounts`. Enabled features such as character creation, character deletion, and the engine bridge use additional
table-specific privileges. Grant runtime access for the enabled features and use installation credentials for schema
changes. See [Game account integration](game-account-integration.md) and [the TFS bridge profile](../integrations/tfs/README.md#choose-your-game-bridge-profile).

## Character Skill Connections

The bulk reader for TFS 1.5 downgrade by Nekiro (8.60) fetches allowlisted skill and progress columns through the
SELECT-only `game` connection. Staging, normalized `game_character_skills`, parent characters, and checkpoints
use only `app`, where publication is atomic.
The skill foreign key is local to `game_characters`, never to the source database or a LAAC account. Public category
metadata and ranking requests do not open a game connection. See [Highscores](highscores.md).

## Online Snapshot Connections

Online snapshots read `players_online` and the approved character columns through the SELECT-only `game` connection.
The MEMORY source is captured once per run and batched locally. Publication, checkpoint, and run completion use one
transaction on `app`; public online pages and profile status use only `app`. Retain REPEATABLE READ isolation for
consistent public reads of snapshot metadata, count, and rows. Neither `game_runtime` nor cross-database foreign keys
are used for online membership.

## Character Death Connections

The death snapshot reads only allowlisted `player_deaths` columns through the SELECT-only `game` connection.
Staging, atomic publication, and checkpoint writes use `app`; public requests use `app` only.
See [Character Death History](deaths.md) for bounds, scheduler settings, and the local MariaDB regression.

## Transport

`GAME_DB_TRANSPORT=direct` supports the supplied local container, loopback/Unix-socket deployment on the game host,
and operator-controlled private networks. `GAME_DB_TRANSPORT=ssh_tunnel` enables persistent public-key forwarding for
a remote game database without exposing MariaDB to the Internet.

In SSH mode, `GAME_DB_HOST` and `GAME_DB_PORT` describe the database as seen from the SSH server, matching the model
used by desktop database clients. The local forwarding endpoint is owned by the tunnel runtime and is not a third
user-facing database host.

Private-key passphrases, strict host-key verification, Docker/systemd operation, admin/CLI diagnostics, and complete
examples are documented in [Game Database Transport](game-database-transport.md).

## Game Drivers

The connection answers how LAAC reaches the game database; a driver answers which schema is present and how rows map to
LAAC data. Drivers are Composer packages registered under stable keys. Core selects one with `GAME_DRIVER`, validates
its API/capabilities, and owns synchronization checkpoints and read-model publication.

The default `null` driver leaves integration disabled and never opens the game connection. Engine-specific SQL does not
belong in `config/database.php`, application workflows, or normal Laravel migrations. See
[Game driver architecture](game-driver-architecture.md), [Game driver development](game-driver-development.md), and
[Game account integration](game-account-integration.md).
