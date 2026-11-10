# LAAC game integration bus — protocol 1

This is an optional, operator-installed **generic command bus**, not a guild-only queue. No TFS core patch or
public HTTP endpoint is required. The first operation is `guild.join.v1` for the Nekiro 1.5 / 8.60 profile.
Other profiles must supply their own source handlers; standard read-only syncs remain independent of this bus.

## Components

- `sql/001_bridge.sql`: generic durable commands, acknowledgements and consumer heartbeat tables in the game DB.
- `lua/bridge.lua`: bounded GlobalEvent dispatcher, capability registry and retry scheduling.
- `sql/003_ping.sql` and `lua/ping.lua`: generic round-trip diagnostics; only bridge journal rows are modified.
- `nekiro-1.5-8.6/`: profile-specific SQL handler, Lua engine preflight and installation guide.
- LAAC `GameBridge`: active-profile transport contract, immutable local intents, result-consumer registry and reconciler.
- LAAC `GameGuild`: authorization, admission handler, local finalization and public UX; the transport has no guild rules.

For deployment, copy the generic SQL installers and the selected profile's SQL handlers to
`data/laac-bridge/sql/` inside TFS. Run them manually from that directory with the game database explicitly selected;
TFS does not execute the files automatically. See the [Nekiro installation guide](nekiro-1.5-8.6/README.md) for the
file mapping, execution order and complete commands. Lua/config files remain in `data/laac-bridge/` as documented.

## Protocol and trust boundary

A command has an opaque ULID, protocol version, operation version, server/profile identity, serialized JSON payload,
SHA-256 integrity fingerprint, creation/expiry times and durable result. `prepared` is local; game states are
`queued`, `applied` and `rejected`. Local `unknown` means the outcome must be reconciled, not that the write failed.
`applied` with no `finalized_at` means the game committed but local application/projection work is unfinished.

Only trusted LAAC runtime credentials can publish commands. The consumer uses static registered handlers; a payload
can never supply SQL, Lua, a procedure name or a filesystem path. Hashes detect inconsistent retries, **not malicious
database administrators**. Protect DB credentials, restrict network access and use least privilege. There is no
shared web token, HTTP listener or access to LAAC's application DB from TFS.
Do not put passwords, credentials, tokens or other secrets in command payloads or results: both journals are durable.

The profile provider resolves the existing runtime game connection. Retries reuse the exact ID and serialized bytes;
duplicate IDs with different metadata are rejected. Source results are checked against the local fingerprint and
scope. A fresh compatible heartbeat/capability is required before accepting a new local intent.

## Why stored procedures

The inspected Nekiro DB wrapper automatically reconnects/retries SQL. Splitting a transaction over Lua `db.query`
calls could continue after a lost transaction. The dispatcher therefore makes **one idempotent CALL per command**.
The handler owns START TRANSACTION, validation, mutation, result and COMMIT. An SQL error rolls back and leaves the
command queued. A reconnect/retry after a successful commit reads the existing final result and makes no new write.
Attempt counters are diagnostic only and are updated outside the business transaction.

Do not use `db.asyncQuery`, `addEvent`, yielding or separate BEGIN/COMMIT calls to implement a command transaction.
Every new handler needs equivalent atomicity/idempotency tests. Repeated failures rotate by last attempt so they do
not starve newer supported commands. Unknown operations are excluded and retained for a compatible consumer.
Procedures must not emit result sets: use `SELECT ... INTO` internally and persist acknowledgements in
`result_json`. The engine DB wrapper is not a general multi-result procedure client.

## Extending the bus

1. Define a new versioned name and bounded payload schema, e.g. `some.operation.v1`.
2. Register an Application result consumer at the provider composition root.
3. Implement source validation/mutation/result in a profile-owned idempotent SQL procedure.
4. Register a Lua handler that verifies required live engine predicates and makes one CALL.
5. Advertise only installed supported handlers; test source errors, replay and local refresh failure.

Do not silently change an existing operation's meaning or protocol schema. Upgrade compatible consumers before
publishers. Never drop/replace a running procedure with commands in flight; disable publishing and drain/reconcile
the queue first. War/rank/leadership/deletion handlers are **not implemented**.

## Operation and recovery

`game:bridge:reconcile` handles at most 100 unfinished local operations per run, oldest checked first. Scheduler runs
it every ten seconds when enabled; Lua polls every two seconds by default. Public lists poll every ten seconds.
No queue worker is required for this flow; a continuously running Laravel scheduler is required for recovery.
System Status exposes a super-admin-only **Run round-trip test** button. It publishes `bridge.ping.v1` and polls for a
`pong` acknowledgement for up to 30 seconds without touching game business tables. The test also works without a
scheduler while the page remains open; the scheduler handles recovery after leaving it. A heartbeat-only probe does
not prove round-trip delivery. A successful ping does not certify installation/permissions of other handlers.
Setting `GAME_BRIDGE_ENABLED=false` stops LAAC delivery/reconciliation; it does not retract commands already queued
in the game database. Stop/reload the TFS consumer as well when suspending source execution for maintenance.

Timeout does not release a recruitment reservation. Missing/invalid acknowledgements, mismatched identities or
missing result handlers require reconciliation/operator investigation. Never delete local intents or source results
to "retry" an uncertain operation. No automatic command/result pruning is shipped: retain both sides' history.

Once TFS confirms admission, projection failure retries **only local refresh**. After confirmed source rejection,
the request returns to pending (or expires), displays a safe reason and may be tried again with a new command.
Cancellation/rejection/expiration cannot modify a processing request. An unavailable bridge does not disable syncs.

Keep both clocks synchronized. Only one live TFS process may consume a given server/profile. After a database
rollback/restore, stop publishing/consuming, inspect both journals and resolve uncertain/restored commands before
re-enabling. A restored DB can also restore old queue states; application success must not be used to recreate
missing source membership blindly. Short TTLs reduce exposure but are not a replacement for restore coordination.

The synchronous TFS DB wrapper can block the game dispatcher during a database outage/reconnect loop. This is an
existing engine limitation; the bus does not promise non-blocking operation or add an unbounded batch. Monitor DB
latency and use a small batch; a non-blocking transport would require a separate engine design.

## Source error logging

Lua emits single-line errors to TFS standard output, prefixed with the durable command ULID when one is known:

```text
[01M71F1A91SENANTCZ2BSMZCMQ][LAAC bridge][ERROR] operation=guild.join.v1 code=sql_call_unconfirmed
```

Use that exact ID to find the row in **Game Bridge Operations** and `laac_bridge_commands`. Codes distinguish
`handler_exception`, `sql_call_unconfirmed`, `payload_read_unavailable` and `attempt_write_unconfirmed`.
Errors without a command use `[bridge]` instead (startup/schema checks, heartbeat, transaction probe or dispatcher).
Raw exception messages, payloads and credentials are not printed by these bridge log helpers. Business rejections
such as `character_online` remain durable result codes, not Lua failures. No success log is emitted on each poll.

There is no extra Lua log file: configure the TFS service manager/stdout redirection to retain console output.
The engine's native SQL/script loader errors may still use its own format; Lua cannot change those prefixes.
A false queue read also means an empty queue in the engine API, so it is not treated as an error on every tick.
Handler exceptions are isolated per command; an unexpected dispatcher exception is caught at the GlobalEvent boundary
and the next tick can retry. Errors while initially loading a missing Lua/settings file still use TFS's loader log.
Deploy the updated `bridge.lua`, `ping.lua`, `guild_join.lua` and `laac_bridge.lua` together, then reload GlobalEvents.

## Tests

```bash
docker compose exec -e LAAC_TEST_MARIADB_BRIDGE=1 php-fpm php artisan test tests/Feature/GameBridgeMariaDbTest.php
bin/artisan test tests/Feature/GuildAdmissionBridgeTest.php
lua5.1 tests/Integration/TfsBridge/consumer.test.lua
```

The MariaDB test creates/drops only its own randomly named disposable database. It never installs anything into the
operator's app/game databases. Override test access with `LAAC_BRIDGE_TEST_HOST`, `LAAC_BRIDGE_TEST_USER` and
`LAAC_BRIDGE_TEST_PASSWORD`. Lua tests mock the engine API; complete the profile's live-server functional checks
before production enablement.
