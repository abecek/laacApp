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

The `game` connection points to the TFS/Open Tibia database. Normal Laravel migrations must not manage the game database. Future schema checks and safe upgrades will live in a dedicated game database subsystem.

Local defaults:

```dotenv
GAME_DB_CONNECTION=mariadb
GAME_DB_HOST=game-db
GAME_DB_PORT=3306
GAME_DB_DATABASE=tfs15downgrade860
GAME_DB_USERNAME=tfs
GAME_DB_PASSWORD=tfs
```

## Remote or Staging Game Database

Do not expose a production MariaDB server publicly for local development. Prefer an SSH tunnel:

```bash
REMOTE_USER=ubuntu REMOTE_HOST=remote-staging-server LOCAL_PORT=3337 bin/open-game-db-tunnel.sh
```

Then use:

```dotenv
GAME_DB_HOST=127.0.0.1
GAME_DB_PORT=3337
```

Direct production game database access should not be the default local workflow.
