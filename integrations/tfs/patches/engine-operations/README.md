# Durable engine operations

See the [native extensions index](../README.md) for version-specific diff locations and the guild extension.

This optional native extension exposes a versioned operation dispatcher to trusted server Lua. It supplies bank
escrow for future LAAC features; installing it does **not** enable house auctions, install a new driver profile or
publish new bridge capabilities. No public talkaction or network endpoint is included.

For the Houses module, this patch and its SQL installer are required for LAAC-managed auctions in
`read_write` mode, but not for `read` mode. Read-only catalog synchronization does not use engine operations.
Write mode also requires the [native house handlers and settlement extension](../house-auctions/README.md);
this bank patch alone is not a complete purchase implementation. See [mode requirements](../../../../docs/engine-operations.md#when-is-the-patch-required-for-houses).

Supported patch baselines: TFS 1.4.2, Nekiro TFS 1.5 downgrade 8.60, and TFS 1.6.
Use the patch for the actual source tree, not just the client's protocol number.

## Install

This directory intentionally contains only this guide and `001_engine_operations.sql`. The selected `.diff`
contains all required C++ headers and implementation fragments and installs them into the engine's `src/` tree.
There are no separate C++ source files to copy from LAAC and no generator to run during installation.

Back up the game database and source checkout. Stop TFS before installing SQL or deploying the replacement binary.
The database, receipts and reservations must use InnoDB. A single engine/dispatcher owns the game database;
`allowClones` must be `false`. Concurrent engine processes and independent SQL bank writers are unsupported.

Copy `001_engine_operations.sql` from this directory into `data/laac-bridge/sql/` for convenient operator installation.
This is a separate engine-extension installer, not a replacement for the bridge's `001_bridge.sql`.

```bash
cd /path/to/tfs/data/laac-bridge/sql
mariadb --default-character-set=utf8mb4 -h GAME_DB_HOST -u INSTALLER -p -D GAME_DB_NAME \
    < 001_engine_operations.sql
```

The installer is repeatable without deleting evidence. Do not delete or truncate either extension table to
"unstick" an operation. No added column or trigger is required in `players`.

From the engine's source root, choose exactly one variant:

| Engine source | Diff under `integrations/tfs/patches/` |
| --- | --- |
| TFS 1.4.2 | `forgottenserver-1.4.2/002-durable-engine-operations.diff` |
| Nekiro 1.5 downgrade 8.60 | `nekiro-1.5-8.6/002-durable-engine-operations.diff` |
| Inspected EK/Nekiro fork | `nekiro-1.5-8.6-ek/002-durable-engine-operations.diff` |
| TFS 1.6 | `forgottenserver-1.6/002-durable-engine-operations.diff` |

### Linux / WSL

Replace both absolute paths below with your own source and selected patch locations:

```bash
cd /path/to/tfs-source
git status --short
operations_patch=/path/to/laacApp/integrations/tfs/patches/forgottenserver-1.4.2/002-durable-engine-operations.diff
git apply --check "$operations_patch"
git apply "$operations_patch"
git diff --stat
cmake -S . -B build-operations
cmake --build build-operations --parallel 2
```

### Windows PowerShell

```powershell
Set-Location 'C:\path\to\tfs-source'
$operationsPatch = 'C:\path\to\laacApp\integrations\tfs\patches\forgottenserver-1.6\002-durable-engine-operations.diff'
git status --short
git apply --check $operationsPatch
git apply $operationsPatch
git diff --stat
```

Build with that engine's supported Visual Studio/CMake toolchain and dependencies. The new headers and `.inc` files
are included by existing translation units; no CMake or project source-list edits are needed. Do not reuse a CMake
cache generated for another source directory. Apply the guild-refresh extension separately if using guild runtime;
the bank extension is independent of `Game.refreshGuild`.

Grant the TFS runtime database principal:

```sql
GRANT SELECT, INSERT ON GAME_DB_NAME.engine_operations TO 'TFS_USER'@'TFS_HOST';
GRANT SELECT, INSERT, UPDATE ON GAME_DB_NAME.engine_bank_reservations TO 'TFS_USER'@'TFS_HOST';
```

Retain its existing player-save permissions on native tables. The engine performs a full normal player save for a
financial operation. LAAC must not directly insert receipts or mutate escrow. Replace the SQL placeholders with
your actual database/principal; use the existing credential-management process rather than embedding a password.

Deploy the newly built binary through your normal process and start TFS. A Lua reload cannot install native APIs.
The API/architecture, failure semantics and required live acceptance tests are documented in
[engine operations](../../../../docs/engine-operations.md).

## Rollback

Drain all operations and return or settle all held reservations before removing consumers. Do not drop the tables:
they are part of the game's financial state and recovery history.

```bash
git apply --reverse --check "$operations_patch"
git apply --reverse "$operations_patch"
```

Rebuild and redeploy the old engine with dependent features disabled. Source reversal does not refund escrow or
undo completed transactions. Restore native bank data, escrow and receipts together when restoring backups.

## Artifact checks

Operators need neither Python nor the original reference checkouts to apply a shipped patch. Repository tests
extract native code directly from the distributed diffs and verify it against their checksum manifests; no local
generator or template directory is required. Run the following from the LAAC root for development validation:

```bash
bin/artisan test --compact tests/Unit/EngineOperationArtifactsTest.php
PYTHONDONTWRITEBYTECODE=1 python3 tests/Integration/TfsOperations/run.py --docker --mariadb
```

Python and g++ are requirements for the optional native test harness, not for applying the patch or running LAAC.
Without `--docker`, tests use `g++` and `php` from PATH. MariaDB testing uses a uniquely named disposable test schema,
never the configured game connection. Private development helpers may exist under ignored `patches/tools/`
subdirectories but are not distributed or maintained as repository dependencies.

Sanitized C++ contract tests use native runtime/binding code with deterministic player/database boundaries and
failure injection. SQL emitted by the runtime is also checked against MariaDB. These checks are **not full engine
builds, real network-disconnect tests, or live client acceptance**; complete those before using real money.
