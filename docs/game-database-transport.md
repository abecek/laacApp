# Game Database Transport

LAAC keeps its application database and the game-engine database on separate Laravel connections. The `game`
connection can use direct TCP/Unix-socket access or a persistent SSH tunnel. SSH is optional: direct loopback or a Unix
socket is appropriate when LAAC and the game server share a host. SSH is recommended when the database is remote and
no private VPN/VPC already protects the route.

Normal Laravel migrations manage only the `app` connection. Transport configuration never modifies the game schema.

## Choosing a Transport

Select exactly one mode:

```dotenv
GAME_DB_TRANSPORT=direct
```

or:

```dotenv
GAME_DB_TRANSPORT=ssh_tunnel
```

There is deliberately no second `GAME_DB_SSH_ENABLED` flag. One enum-like setting prevents contradictory states.
Invalid transport values fail only game-database diagnostics and future game operations; they do not prevent Composer,
configuration repair, or unrelated Artisan commands from starting.

## Direct Connection

The supplied local Docker stack uses its private service name:

```dotenv
GAME_DB_TRANSPORT=direct
GAME_DB_CONNECTION=mariadb
GAME_DB_HOST=game-db
GAME_DB_PORT=3306
GAME_DB_DATABASE=tfs
GAME_DB_USERNAME=tfs
GAME_DB_PASSWORD=tfs
GAME_DB_SOCKET=
```

For LAAC and MariaDB on the same non-containerized server, prefer loopback or a Unix socket:

```dotenv
GAME_DB_TRANSPORT=direct
GAME_DB_HOST=127.0.0.1
GAME_DB_PORT=3306
```

or:

```dotenv
GAME_DB_TRANSPORT=direct
GAME_DB_SOCKET=/run/mysqld/mysqld.sock
```

A remote direct connection is supported for an operator-controlled private network or VPN. Do not expose MySQL or
MariaDB publicly merely to connect LAAC. Restrict the database account and firewall to the required source and target.

## SSH Mental Model

The user-facing settings follow the same model as database clients such as DBeaver:

```text
SSH settings                         Database settings
GAME_DB_SSH_HOST                     GAME_DB_HOST
GAME_DB_SSH_PORT                     GAME_DB_PORT
GAME_DB_SSH_USER                     GAME_DB_DATABASE
private key                          GAME_DB_USERNAME/PASSWORD
```

`GAME_DB_HOST` is the database address **as seen from the SSH server**. It is not the local forwarding listener.

The standard Docker topology is:

```text
PHP-FPM
  -> 127.0.0.1:3337 in the shared container network namespace
  -> SSH game.example.com:22
  -> database 127.0.0.1:3306 as seen from game.example.com
```

The local listener is an implementation detail managed by the tunnel runtime. Its port defaults to `3337` and is
configurable only to avoid a collision:

```dotenv
GAME_DB_SSH_LOCAL_PORT=3337
```

### Game database on the SSH host

```dotenv
GAME_DB_TRANSPORT=ssh_tunnel

GAME_DB_CONNECTION=mariadb
GAME_DB_HOST=127.0.0.1
GAME_DB_PORT=3306
GAME_DB_DATABASE=tfs
GAME_DB_USERNAME=laac_game
GAME_DB_PASSWORD=replace-me

GAME_DB_SSH_HOST=game.example.com
GAME_DB_SSH_PORT=22
GAME_DB_SSH_USER=laac-tunnel
```

### Bastion with a separate private database

```dotenv
GAME_DB_SSH_HOST=bastion.example.com
GAME_DB_HOST=10.20.0.15
GAME_DB_PORT=3306
```

The bastion must be allowed to reach `10.20.0.15:3306`; the database still does not need a public listener.

## SSH Secret Files

LAAC supports an OpenSSH private key with or without a passphrase. The secret directory must be outside the repository:
the repository itself is bind-mounted into PHP-FPM, Nginx, and Node containers and is also used by other Docker build
contexts. `bin/compose` refuses to start the SSH profile when the resolved secret directory is inside the repository.

The standard container mounts an external host directory read-only into the tunnel sidecar:

```dotenv
GAME_DB_SSH_SECRETS_DIRECTORY=../.laac-secrets/game-db-ssh
GAME_DB_SSH_PRIVATE_KEY_FILE=/run/secrets/game-db-ssh/private_key
GAME_DB_SSH_KNOWN_HOSTS_FILE=/run/secrets/game-db-ssh/known_hosts
GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE=
```

With an encrypted key, add:

```dotenv
GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE=/run/secrets/game-db-ssh/passphrase
```

The passphrase is a file, not a literal `.env` value. The sidecar loads the key into its private `ssh-agent`; the
passphrase is never placed in a process argument, PHP-FPM, the application database, an admin response, or an audit
event. The key is copied to an ephemeral tmpfs file before OpenSSH reads it.

Create the secret directory and key:

```bash
install -d -m 0700 ../.laac-secrets/game-db-ssh
ssh-keygen -t ed25519 -a 100 -f ../.laac-secrets/game-db-ssh/private_key
chmod 0600 ../.laac-secrets/game-db-ssh/private_key
```

`ssh-keygen` asks for an optional passphrase. When one is used, store the same value in a protected passphrase file:

```bash
chmod 0600 ../.laac-secrets/game-db-ssh/passphrase
```

The private key, passphrase, and `known_hosts` files must use mode `0400` or `0600`. The sidecar fails closed before
loading a key when any configured secret file is empty or has broader permissions. Do not copy these files back into
the repository for convenience.

## Host-Key Verification

Strict host-key checking is mandatory. Populate the mounted `known_hosts` file before starting the tunnel:

```bash
ssh-keyscan -p 22 game.example.com > ../.laac-secrets/game-db-ssh/known_hosts
chmod 0600 ../.laac-secrets/game-db-ssh/known_hosts
```

`ssh-keyscan` retrieves a key but does not prove its authenticity. Compare its fingerprint with a value obtained from
the server operator, console, or another trusted channel before accepting it:

```bash
ssh-keygen -lf ../.laac-secrets/game-db-ssh/known_hosts
```

LAAC never uses `StrictHostKeyChecking=no`. A changed server key stops the tunnel until an operator investigates and
updates the verified file.

## Restricting the SSH Account

Production SSH transport requires a dedicated identity with no shell or administrative purpose. Do not reuse a
personal, deployment, backup, or server-administration key: the client-side `-N` flag limits the running LAAC process,
not what a stolen unrestricted key could do.

Generate the exact restricted `authorized_keys` entry from the dedicated public key and the database endpoint as seen
from the SSH server:

```bash
bin/game-db-ssh-authorized-key ../.laac-secrets/game-db-ssh/private_key.pub 127.0.0.1 3306
```

Install its output in the dedicated SSH user's `authorized_keys`. It has this form:

```text
restrict,port-forwarding,permitopen="127.0.0.1:3306",command="/bin/false" ssh-ed25519 AAAA... laac-game-db-tunnel
```

For a bastion, replace the `permitopen` target with the private database address. `restrict` disables shell-adjacent
features and forwarding; `port-forwarding` re-enables forwarding, `permitopen` limits local forwarding to the one
literal database endpoint, and the forced `/bin/false` command rejects shell, command, and subsystem sessions. LAAC's
`-N` transport requests no remote session, so it remains compatible with that forced command. Confirm the `/bin/false`
path on the SSH server, then verify that the key cannot open a shell or forward to another destination before
production. The database user should separately have only the SQL privileges required by the enabled features.
Read-only synchronization requires `SELECT`; account/character creation and the optional bridge have their own
narrowly scoped grants described in their installation guides.

## Docker Operation

`bin/compose` honors an exported `GAME_DB_TRANSPORT` first and otherwise reads it from `.env` without sourcing or
executing that file.

- `direct` enables the `local-game-db` Compose profile.
- `ssh_tunnel` enables the `game-db-ssh` profile.

`bin/down` always includes both profiles so switching `GAME_DB_TRANSPORT` cannot leave the previously selected
database or tunnel container attached to the Compose network.

Start or rebuild normally:

```bash
bin/up --build
```

### Applying Configuration Changes

The running SSH sidecar keeps the environment and an ephemeral copy of its key material from container startup.
`bin/clear` refreshes Laravel configuration only; it cannot reconfigure an existing SSH process.

Recreate the sidecar after changing any `GAME_DB_SSH_*` value, `GAME_DB_HOST`, `GAME_DB_PORT`, or the contents of the
private-key, passphrase, or `known_hosts` files:

```bash
bin/clear
bin/up --force-recreate game-db-tunnel
```

This is required even when a diagnostic run immediately after `bin/clear` still succeeds: until recreation, that
diagnostic is exercising the previously established forward.

Changes limited to `GAME_DB_DATABASE`, `GAME_DB_USERNAME`, `GAME_DB_PASSWORD`, `GAME_DB_RUNTIME_USERNAME`, or
`GAME_DB_RUNTIME_PASSWORD` do not alter the TCP forward. Clear Laravel's configuration and restart any long-running
workers that use the game connections; the tunnel sidecar does not need recreation. In `direct` mode, all database
connection settings belong to Laravel, so no SSH sidecar exists to recreate.

When switching between `direct` and `ssh_tunnel`, recreate the selected topology:

```bash
bin/down
bin/up --build
bin/clear
```

The SSH sidecar shares the `php-fpm` network namespace, binds only to loopback, and publishes no database-forwarding
port on the host. Its build context contains only the tunnel runtime files. The container runs as the configured
unprivileged UID/GID with all Linux capabilities dropped, `no-new-privileges`, a read-only root filesystem, and a small
`/tmp` tmpfs. It uses public-key authentication only, verifies `known_hosts`, exits when the forward cannot be created,
and uses SSH keepalives plus container restart policy to recover from connection loss.

Raw Compose users must select the matching profile explicitly:

```bash
docker compose --profile local-game-db up -d
docker compose --profile game-db-ssh up -d
```

## Non-Docker Operation

The example unit at `deploy/systemd/laac-game-db-tunnel.service.example` runs the same tunnel entrypoint under systemd.
Copy and adapt it rather than enabling the repository file directly. Install `autossh`, OpenSSH client tools, and
`util-linux`, create a dedicated `/etc/laac/game-db-tunnel.env`, and point the unit at the deployed script paths.

The tunnel-specific environment file needs only SSH/forwarding values; do not expose `APP_KEY` or unrelated application
secrets to the service. Bind the local forward to `127.0.0.1`, enable restart-on-failure, and start the tunnel before
workers or scheduled tasks that require the game database. The example unit runs as `laac`, applies an empty capability
bounding set, `no-new-privileges`, protected system/kernel namespaces, and a restrictive umask. Its secret files must be
owned and readable by that service identity while remaining unavailable to other users.

The interactive `bin/open-game-db-tunnel.sh` helper is intended for development and operator troubleshooting. It uses
strict host verification but lets OpenSSH prompt for a private-key passphrase. It is not the persistent production
supervisor.

## Diagnostics

The CLI exposes three safe commands:

```bash
bin/artisan game-db:ssh-test
bin/artisan game-db:connection-test
bin/artisan game-db:status
```

`game-db:ssh-test` verifies that the persistent local forward exposes a database greeting. It does not load SSH keys
into PHP or create a second SSH connection. In `direct` mode it reports that SSH does not apply and exits successfully.

`game-db:connection-test` opens a fresh Laravel `game` connection, authenticates, executes `SELECT 1`, disconnects, and
returns a sanitized result. `game-db:status` runs the relevant layers in order.

Super admins have equivalent **Test SSH tunnel** and **Test game DB connection** actions on System Status. Other admins
may view System Status when authorized but cannot see or invoke the diagnostic actions. Tests have a per-admin cooldown
and create immutable audit events containing only result, transport, failure category, duration, and correlation data.

Diagnostics never display database/SSH usernames, hosts, passwords, file paths, DSNs, private keys, passphrases, raw
driver exceptions, or `known_hosts` contents.

## Troubleshooting

`configuration_invalid` means a required value for the selected transport is missing or malformed. Empty SSH values
are valid in `direct` mode.

`tunnel_unavailable` means the local persistent forward did not expose the database target before the timeout. Inspect
the sidecar/systemd logs for host-key, authentication, key-unlock, network, or `permitopen` failures. PHP intentionally
does not receive those secrets and cannot always distinguish the exact SSH-layer cause.

`database_authentication_failed` means forwarding reached the database but its SQL credentials were rejected.

`database_unavailable` means the selected direct or forwarded endpoint did not accept a connection. Confirm bind
addresses, firewalls, the database service, and the target as seen specifically from the SSH host.

After changing transport or credentials, rebuild Laravel configuration and restart every long-running process:

```bash
bin/clear
bin/restart
```

Changing a private key, passphrase, or `known_hosts` also requires recreating/restarting the SSH sidecar or systemd
service so its in-memory agent reloads the secret.
