# Database Connections

The application uses two separate database connections.

## Application Database

The `app` connection stores Laravel application data such as users, sessions, queues, cache metadata, settings, permissions, content, and future audit records.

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

## Game Database

The `game` connection points to the TFS database. Normal Laravel migrations must not manage the game database. Future schema checks and safe upgrades will live in a dedicated game database subsystem.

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
[Game driver architecture](game-driver-architecture.md) and [Game driver development](game-driver-development.md).
