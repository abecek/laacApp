# Game Account Integration

Game-account bans use a separate [moderation and synchronization workflow](bans.md), not credential reconciliation
or Players Online. `credentials_managed` controls credential writes only; ban writes have their own configuration,
permissions, source identity checks, and journal. Ban sync, public badges, and the write flag are enabled by default,
but writes require `GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID` to identify an existing technical TFS character
(`players.id`, group 4, 5, or 6). Direct status editing cannot bypass that workflow.

Game-account integration is enabled by default. Registration provisions the linked TFS account synchronously through
the selected driver's runtime SQL connection. It works without Game Bridge, Lua, C++ patches or a scheduler.
LAAC keeps plaintext passwords and reusable engine credential hashes out of its storage, queues, logs and jobs.

If registration shows “Account creation is temporarily unavailable”, check the daily
`storage/logs/game-account-operations-YYYY-MM-DD.log` for `game_account.setup_failed`.
An `AccountMakerSetupException` with `driver_disabled` means registration requested a game account while
`GAME_DRIVER` was set to `null`. Select the driver and matching schema profile and configure the runtime SQL user,
or set `GAME_ACCOUNT_INTEGRATION_ENABLED=false` for portal-only registration. Character creation has a separate
[starter configuration and enable switch](character-creation.md#setup).

This document covers account provisioning, credential writes, legacy reconstruction, and reconciliation.
Character bulk synchronization and public search/profiles/highscores are implemented separately through the
[game-driver synchronization architecture](game-driver-architecture.md), which also owns skill and online projections.
Equipment is not synchronized.

## Why LAAC Stores a Link Instead of a Game Account Copy

`users` is the canonical LAAC identity table. LAAC does not create a second `game_accounts` mirror because that would
duplicate nickname, email, and password ownership and create an avoidable synchronization problem inside the
application database.

LAAC also does not add an engine-specific column such as `users.tfs_account_id`. Instead,
`user_game_account_links` records this neutral association:

```text
LAAC user -> logical server key -> driver/profile -> external account ID
```

The separate link is intentional:

- core stays independent from TFS table and column names;
- one LAAC installation can support a different engine through another package;
- server identifiers keep link records scoped; the current runtime supports one game world;
- changing a driver or schema profile does not require redesigning `users`;
- link lifecycle and reconciliation state do not pollute the authentication model.

`game_account_operations` is a sanitized operation journal. It records operation type, status, safe failure category,
correlation ID, and duration. It never stores a submitted password, engine password hash, database query, host,
credential, or arbitrary driver exception message. Registration resumption uses an `APP_KEY`-keyed digest of bounded
identity, driver, and submitted-password context. The password is never stored, a retry with a different password
cannot claim a game-committed operation, and a database-only leak cannot test guesses without also compromising
`APP_KEY`.

## Game Account Dashboard

`/account` shows the authenticated user's link state for the configured server, driver, and profile.
Only active compatible links expose the owned character list. Ownership uses the exact external account ID from
the persisted link, never a matching name or email. Source-hidden, deleted, or missing rows are omitted; a
character gets a profile link only if its public name is unambiguous and the profile is accessible.

The dashboard only reads LAAC. Locally published rows can appear before the first bulk sync; the compatible
character checkpoint or newer account-refresh timestamp supplies the last sync time and distinguishes unavailable data from
a synchronized empty list. Disabling account writes does not hide an existing compatible link or its characters.
Opening the dashboard does not contact the engine or schedule synchronization.

Registration starts in LAAC. Import and reconstruction are for onboarding existing TFS accounts. Character
creation uses database/JSON templates and immediately publishes an account snapshot without waiting for bulk.
A failed local publication retries the read/publication, not another insert. See
[Character creation](character-creation.md) for setup, equipment and unknown-commit recovery.

## One-time linking when onboarding an existing TFS server

Use this operator-only command when a verified active LAAC user and their TFS account already exist:

```bash
bin/artisan game:accounts:link-existing id 123 2 --dry-run
bin/artisan game:accounts:link-existing nickname abecek --dry-run
bin/artisan game:accounts:link-existing email player@example.test --dry-run
```

In ID mode, supply the LAAC user ID first and the TFS account ID second. Nickname and email modes require a
unique case-insensitive match in each database. All modes verify that both nickname and email agree, and reject
an existing link or outstanding reconstruction. The operator must independently verify ownership before applying
the command. Run the chosen command again without `--dry-run` to publish the link and audit entry in LAAC.

This command uses the configured driver/profile and the read-only game connection. It accepts privileged TFS
accounts without adding them to public recovery. The command itself never writes to TFS.

### Credential management per link

Check `user_game_account_links.credentials_managed` in the **LAAC app database** for the relevant user and server.
This is a per-link setting, not a TFS field or an environment variable:

- `0` (`false`): `link-existing` creates this read-only link. An active link shows owned characters in My Account,
  but password changes, password resets, and email changes affect only the LAAC account. TFS keeps its own
  credentials.
- `1` (`true`): registration and standard reconstruction use this managed mode. With
  `GAME_ACCOUNT_INTEGRATION_ENABLED=true`, confirmed password changes, password resets, and email changes are
  also applied to the linked engine account when the link is active, compatible, and the driver supports the
  operation. With integration disabled, those changes affect only LAAC.

If the portal and engine identities diverge later, reconciliation can put the link back into review.
Do not roll back to code that does not honor read-only links while game-account writes remain enabled.

## Enabling the Integration

Select the driver and an explicit schema profile, then configure separate runtime credentials. The example below
also opts into scheduled reconciliation of existing links, which is independently disabled by default.

```dotenv
GAME_DRIVER=tfs
GAME_DRIVER_PROFILE=nekiro-1.5-8.6
GAME_SERVER_KEY=primary

GAME_DB_USERNAME=laac_game_reader
GAME_DB_PASSWORD=replace-read-password
GAME_DB_RUNTIME_USERNAME=laac_game_runtime
GAME_DB_RUNTIME_PASSWORD=replace-runtime-password

GAME_ACCOUNT_INTEGRATION_ENABLED=true
# Optional defense in depth: reserve the engine account but keep its login credential unusable until email verification.
GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=true
GAME_ACCOUNT_PROVISIONING_PREPARED_TIMEOUT_TIME=5m
GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECONCILIATION_ENABLED=true
GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_SCHEDULE="*/10 * * * *"
GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONCILIATION_BATCH_SIZE=100
```

Run these checks before exposing registration:

```bash
bin/clear
bin/artisan game:driver:status
bin/artisan game:driver:schema-check
bin/artisan game-db:connection-test
bin/artisan game:accounts:status
```

The `game` connection uses `GAME_DB_USERNAME` for schema inspection, account lookup/import, and character bulk reads.
Grant it only `SELECT`. The `game_runtime` connection reaches the same database endpoint through
`GAME_DB_RUNTIME_USERNAME` and needs only the account-table privileges required by enabled writes: currently `SELECT`,
`INSERT`, and `UPDATE` on `accounts`. Do not give either account schema-management or administrative privileges.

Separate credentials are required even when both connections use the same direct host or SSH tunnel. This prevents a
future read mapper or reporting query from silently inheriting account-write authority.

When `GAME_ACCOUNT_INTEGRATION_ENABLED=false`, registration and credential changes remain LAAC-only and do not resolve
a driver or open either game database connection.

`GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN` is independent from the global integration switch. It is disabled by default for
backward compatibility. Enabling it requires a driver that declares both
`accounts.login.block_pending_email_verification` and its matching marker interface. Registration fails closed when a
selected driver cannot guarantee an unusable provisional credential. Turning the flag off affects new registrations;
already-pending links must still finish activation before their game credentials become usable.

## Official TFS Driver Profiles

The bundled `laac/tfs-game-driver` package registers the stable `tfs` key. It supports these explicit account schemas:

- `tfs-0.4`;
- `tfs-1.4.2`;
- `nekiro-1.5-8.6`;
- `tfs-1.6`.

Profiles are explicit rather than auto-detected. Two schemas can look similar while assigning different meaning,
defaults, or constraints to the same columns. Requiring the operator to choose a known profile prevents a convenient
heuristic from silently writing through the wrong mapping. `game:driver:schema-check` then verifies the selected
profile against bounded schema metadata without returning a dump or source rows.

The current profiles use SHA-1 because these TFS account schemas and clients expect that engine credential format.
This is a fixed compatibility rule owned by the bundled driver package, not an application setting. Laravel still
stores its own password using the configured application hasher; SHA-1 is not used for portal authentication.

## Registration Semantics

With integration enabled, public registration performs the following work during the live request:

1. validate LAAC input and current agreement acceptance;
2. commit a prepared, user-less operation journal row in the `app` database;
3. pass the plaintext password and requested credential state directly to the active driver;
4. let the driver insert the account inside a local `game_runtime` transaction; normally it hashes the password, but
   with `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=true` it stores a driver-owned unusable provisional credential instead;
5. mark the journal `game_committed`, storing only the external account ID;
6. create the pending LAAC user, neutral link, agreement acceptance, and completed operation state in one local `app`
   transaction;
7. send the normal verification notification after the LAAC transaction commits.

The official TFS driver implements the provisional state as an exact 40-character value outside TFS's lowercase
hexadecimal SHA-1 output space. It begins with `!`, so no password submitted to an unmodified supported TFS login server
can produce an equal value. The account row still reserves its external name and email. LAAC stores the neutral link as
`pending_email_verification`, and reconciliation deliberately excludes this state so a matching external row cannot
silently unlock it.

When the user opens the verification link, GET validates the link and renders a password form without changing either
identity. POST checks the submitted current password against Laravel's one-way hash before consuming the token. LAAC
then marks the email verified and attempts a synchronous game-password update with the same plaintext. Successful
activation changes the link to `active`; no reversible password or TFS hash is retained.

The ordering is intentionally fail-closed for game access. If the game write fails, the LAAC email remains verified but
the external credential remains unusable and the link stays `pending_email_verification`. The next successful LAAC
login redirects directly to Account Security, with this recovery destination taking priority over an ordinary safe
post-login target. This applies after both password-only and 2FA-completed login. The user can submit the current
password there again. This retry creates a separate sanitized `activate_credentials` operation. It never reuses or
stores password material from the earlier request.

With `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=false`, the driver writes the normal engine password during registration and
the existing one-click email verification behavior remains unchanged. Such a fresh TFS account normally has no
characters, but the engine login server can authenticate it before LAAC email verification; operators who require a
strict login boundary should enable the flag.

The request fails if the game account cannot be provisioned. A conflicting external nickname or email becomes a field
validation error rather than an unhandled exception. Other driver, schema, transport, or permission failures fail
closed, render a generic temporary-unavailability message, and do not leave a registered LAAC identity. Infrastructure
details remain available only through the sanitized operation journal and logs.

There is no portable ACID transaction spanning two independent databases. Calling both local transactions from one
request does not turn them into a distributed transaction. LAAC therefore commits a prepared journal row before the
game write and moves it to `game_committed` after the driver returns an external ID. If the game commit succeeds and the
later LAAC identity transaction fails, an exact retry can resume only from that trusted LAAC journal row.

Concurrent identical submissions do not run two engine inserts. A fresh `prepared` row blocks the duplicate request;
after the configured timeout, a row left prepared by a crashed process may be retried. Keep the timeout above the game
database connection/write timeout so a legitimately slow first request is not mistaken for an abandoned operation.

The TFS driver itself always rejects an already-existing engine row, even when its email and password hash happen to
match. Treating matching credentials as proof of an interrupted LAAC registration would let the normal registration
form claim old game accounts and bypass the explicit reconstruction flow. A crash in the very small interval
between the engine commit and LAAC recording `game_committed` therefore requires operator reconciliation/import rather
than unsafe automatic claiming.

This design is preferred over sending registration to RabbitMQ because the player expects the portal and game login to
exist together, while putting plaintext or a reusable engine hash in a durable queue would create credential material
at rest.

## Email and Password Changes

Confirmed email changes, authenticated password changes, and guest password resets update a linked game account during
the same live request. Each database still owns its local transaction, and the operation journal records the outcome.
If the driver write fails, the LAAC identity change is not committed. Public confirmation and reset endpoints return a
generic retry-later message instead of exposing driver exceptions, SQL, hosts, or database credentials.

Authenticated password change has one deliberate extra step: the email confirmation page asks the user to re-enter
the same new password originally submitted. The pending token stores only Laravel's one-way password hash. A bcrypt
hash cannot be converted into the SHA-1 value expected by TFS, so the confirmation request needs the plaintext again.
LAAC verifies it against the pending Laravel hash, passes it directly to the driver, and discards it after the request.

The alternatives are weaker:

- storing plaintext until email confirmation creates an obvious credential secret at rest;
- storing the engine hash creates a reusable game-login credential at rest;
- putting either value in a queued job only moves the same risk to another system;
- changing only LAAC would silently split the portal and game passwords.

Email and password updates are idempotent. Repeating an already-applied value succeeds even when the database reports
zero changed rows. When integration is enabled, every credential change fails closed unless an active link exists for
the configured server and matches the active driver/profile. This rule also covers a link removed between issuing a
confirmation token and consuming it. LAAC never commits only its side of the credential change in that state.

An authenticated password-change request checks this invariant before creating a token or sending mail, then checks it
again during confirmation. Guest password resets and email-change confirmations enforce it when the credential is
about to be committed. Existing LAAC users without links must complete the explicit, tokenized reconstruction flow
before changing shared credentials. Operators who intentionally want LAAC-only identities
must explicitly disable game-account integration; LAAC does not guess which external account belongs to an unlinked
user.

## Reconstructing Pre-Existing Engine Accounts

An installation connected to an existing server holds engine accounts that have no LAAC identity. Normal registration
must never claim one, so recovery is an explicit, operator-driven flow with its own neutral table.

```bash
bin/artisan game:accounts:import --dry-run
bin/artisan game:accounts:import
bin/artisan game:accounts:send-reconstruction-links --dry-run
bin/artisan game:accounts:send-reconstruction-links
```

Import requires the active driver to declare `accounts.read.bulk`, reads through the read-only `game` connection with a
keyset over the engine's account key, and records what the engine holds in `game_account_reconstructions`. It creates no
LAAC identity, contacts nobody, and holds an exclusive per-server lock so a second concurrent sweep fails fast. A dry run
performs the same classification inside a transaction it rolls back, so its counters are exact without persisting
anything.

Each observed account is then classified, and the first matching rule wins:

| Status | Meaning |
| --- | --- |
| `ready` | eligible; the only status the delivery queue picks up, together with `expired` |
| `excluded` | the driver reported the account as administrative or technical |
| `no_contact` | the engine holds no usable address, so the owner cannot be reached |
| `conflict` | parked with a reason: `duplicate_email`, `nickname_taken`, `nickname_invalid`, or `already_linked` |
| `link_sent` | a one-time link is outstanding |
| `completing` | a request atomically claimed the link and is executing the journaled cross-database operation |
| `expired` | every issued link lapsed unused; re-queued until the attempt cap |
| `completed` | terminal; the identity exists |
| `revoked` | terminal; an operator took the account out of the flow |

In TFS 1.5 downgrade by Nekiro (8.60), Tutor (`accounts.type = 2`) and Senior Tutor (`3`) follow the same
reconstruction rules as ordinary players. Gamemaster (`4`) and higher remain excluded from public email
recovery. Repeat the account import to reclassify previously observed tutor accounts; import does not send
recovery links.

Ownership is never guessed. When several engine accounts share one normalized address, every member of that group is
parked rather than offered, because a shared address cannot identify one owner. An account whose address already belongs
to a LAAC identity is skipped and only counted, so a live identity's address is never duplicated into a second table.
An account that already has a neutral link is skipped at enumeration: it is not a recovery candidate, and recording one
would grow this table alongside `users`.

Repeated imports are idempotent and every sweep has a durable `import` journal row, including dry runs and failed runs.
`completed` and `revoked` records are never reopened. A delivered record keeps its link only while its normalized name,
normalized address, and privilege flag remain unchanged. A material change atomically revokes the outstanding token and
returns the record to classification; harmless case or surrounding-whitespace changes do not. Every other record is
re-classified, which is how a conflict clears once the operator corrects the engine data. A record never observed in a
sweep is left untouched rather than deleted, so a driver fault cannot erase operator state.

Delivery is deliberately separate and disabled by default, so an operator reviews the parked records before any player is
contacted. The queue selects a bounded batch oldest-first, prefers records never contacted, caps repeated delivery with
`GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_MAX_SEND_ATTEMPTS`, and records the attempt before mailing so one undeliverable address
cannot starve the batch. Exactly one link per record is usable: issuing revokes the previous one. Mail leaves after the
issuing transaction commits, to an on-demand recipient, because no LAAC user exists yet.

Opening the link renders a password form and changes nothing. Submitting it atomically claims the exact token and moves
the record from `link_sent` to `completing`, then re-checks privilege, contactability, shared addresses, nickname format,
existing links, LAAC nickname/address availability, and the active driver's key/profile before the engine write:

1. commits a `reconstruct` journal row before touching the engine;
2. overwrites the engine password through the driver's password capability;
3. records `game_committed`;
4. creates the `users` row, the neutral link, the consumed token, and the completed journal state in one local `app`
   transaction.

Using the link is treated as proof that the recipient controls the address the engine recorded, which is the same
standard the ordinary verification link applies. The identity is therefore created `active` with a verified address and
the link goes straight to `active`; no second verification email is sent. A completion notice goes to the mailbox,
because that is the only signal a real owner would get if a recycled or intercepted address were used.

The ordering is fail-closed. A driver failure leaves the record `link_sent` with its token unused, so the same link can
be retried. A precondition that changed after delivery parks the record and revokes the link instead of creating a
colliding identity. The one state needing manual work is a failure after the engine write but before the LAAC
transaction commits: the record is parked, the link revoked, and `game_account.reconstruction_partial_commit` written at
error level, which is the operator's only signal.

A fresh `prepared` or `game_committed` operation blocks a concurrent submission before it can call the driver. After
`GAME_ACCOUNT_RECONSTRUCTION_COMPLETION_PREPARED_TIMEOUT_TIME`, an abandoned claim can be recovered; the engine
password overwrite is deliberately repeated because it is idempotent. File-logger failures after a successful local
commit are reported separately and never rewrite completed database state or turn success into a player-visible error.

Because the record reserves an identity, public registration refuses a nickname or address owned by a non-terminal
record. That rule lives in LAAC rather than in the driver, because the engine-side check is bypassed entirely when
`GAME_ACCOUNT_INTEGRATION_ENABLED=false`.

## Reconciliation

Reconciliation checks only existing LAAC links. It never imports unrelated engine accounts:

```bash
bin/artisan game:accounts:reconcile --dry-run
bin/artisan game:accounts:reconcile
bin/artisan game:accounts:status
```

For each bounded ordinary `pending`, `active`, or reconciliation-required link, the active driver looks up the external
account by stored ID, or by nickname while a pending link has no ID. LAAC compares normalized nickname and email and then either marks the link active or
`reconciliation_required`. It does not overwrite conflicting identities automatically because choosing which database
is correct is an account-security decision, not a synchronization heuristic.

Links in `pending_email_verification` are never selected by reconciliation. Only password-confirmed activation may
unlock them.

The schedule is independent from character bulk/delta schedule configuration. Keep it enabled after account writes are
enabled so rare cross-database partial commits and manual engine-database edits become visible. The batch limit bounds
load on the live game database.

## Operational Visibility

The protected System Status page shows whether account integration is disabled, enabled, misconfigured, or has links
requiring attention. It reports active, email-verification-pending, and reconciliation-required counts only and does
not expose external account IDs or connection details. `game:accounts:status` exposes the same bounded lifecycle counts
plus reconstruction counts per status, including how many records still require an operator decision.

The protected **Account Reconstructions** grid lists imported records with their status, conflict reason, privilege flag,
delivery timestamps, and attempt count. It is read-only apart from two confirmed record actions: resending a link, which
revokes the previous one, and revoking a record, which is terminal and invalidates every usable link. Reading the grid
uses `game.accounts.reconstruction.view`; both actions require the separate `game.accounts.reconstruction.manage`. There
are no bulk operations, because mass delivery and mass revocation are the largest operator-error surface in this flow.

`storage/logs/game-account-operations.log` is a daily rotating operations log. Configure its threshold and retention:

```dotenv
GAME_ACCOUNT_OPERATIONS_LOG_LEVEL=info
GAME_ACCOUNT_OPERATIONS_LOG_RETENTION_TIME=30d
```

Use the operation journal, correlation ID, safe failure category, and driver diagnostics together. Do not add raw SQL,
submitted credentials, database exception text, or full account records to operational logs while debugging.

## SSH Transport

Account read and runtime connections share the transport configured by `GAME_DB_TRANSPORT`. In `ssh_tunnel` mode they
share the one loopback forward but authenticate to MariaDB as different users. Changing runtime database credentials
requires `bin/clear` and restarting long-running workers; it does not require recreating the SSH sidecar. Changing the
SSH endpoint, target, key, passphrase, or `known_hosts` does require recreating the sidecar as documented in
[Game database transport](game-database-transport.md#applying-configuration-changes).

## Scope Boundary

This integration does not:

- copy game account rows into a second LAAC account table;
- synchronize characters, skills, equipment, online state, guilds, or highscores;
- project portal TOTP into `accounts.secret`;
- create or delete characters;
- grant premium time.

These exclusions describe the account integration boundary, not missing functionality across the whole application.
Character bulk synchronization is implemented by `GameDriver`, and public highscores query its local projection.
Other datasets and character/premium writes require separate capabilities and workflows.
