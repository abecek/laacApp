# Optional TFS native extensions

This directory owns operator-applied engine patches, their version-specific source manifests, and any SQL required
by an extension. These are compiled C++ changes, not the generic Lua/SQL command bus. Installing a patch does not
automatically activate LAAC features or add a supported driver profile.

## Extensions and installation guides

| Extension | Native API | Installation guide | Extra SQL |
| --- | --- | --- | --- |
| Guild runtime refresh | `Game.refreshGuild(guildId)` | [Guild refresh](guild-runtime-refresh/README.md) | None |
| Durable operations and bank escrow | `Game.executeOperation`, `Game.getOperationResult` | [Engine operations](engine-operations/README.md) | [Installer](engine-operations/001_engine_operations.sql) |

The guides contain apply/build/rollback commands, prerequisites, permissions and live acceptance procedures.
Guild and bank extensions are independent. Their LAAC/Lua consumers determine which extension is required.
The bank prerequisite does not enable house auctions on its own.

## Layout and engine variants

```text
patches/
  README.md                         # This index
  guild-runtime-refresh/README.md   # Guild extension installation
  engine-operations/                # Bank extension installation and SQL
  forgottenserver-1.4.2/             # Version-specific diffs and source manifests
  forgottenserver-1.6/
  nekiro-1.5-8.6/
  nekiro-1.5-8.6-ek/
  tools/                            # Ignored local helpers; not distributed
```

Each applicable engine directory contains `001-guild-runtime-refresh.diff` with `baseline.json`, and/or
`002-durable-engine-operations.diff` with `operations-baseline.json`. The unmodified Nekiro directory supplies only
the banking extension; the inspected EK variant also has guild refresh. Do not select a patch solely by client
protocol number or assume that custom forks match the recorded source checksums.

Patch locations are stable across extensions so operator `git apply` commands remain version-specific. All new
native source files are embedded in the diffs; no ignored templates or Python generators are needed to install them.
No original engine checkout is modified or deployed automatically. Preserve patch bytes as configured in
`.gitattributes` and rebuild the complete engine after application.

Local helpers, if present, live in `tools/guild-runtime-refresh/` and `tools/engine-operations/`. They are not part of
the repository and must not be required by installation instructions or repository tests. See each extension's
guide for available artifact checks and the distinction between boundary tests and full engine/live validation.
