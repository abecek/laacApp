# Optional TFS native extensions

This directory owns operator-applied engine patches, their version-specific source manifests, and any SQL required
by an extension. These are compiled C++ changes, not the generic Lua/SQL command bus. Installing a patch does not
automatically activate LAAC features or add a supported driver profile.

## Extensions and installation guides

| Extension | Native API | Installation guide | Extra SQL |
| --- | --- | --- | --- |
| Guild runtime refresh | `Game.refreshGuild(guildId)` | [Guild refresh](guild-runtime-refresh/README.md) | None |
| Durable operations and bank escrow | `Game.executeOperation`, `Game.getOperationResult` | [Engine operations](engine-operations/README.md) | [Installer](engine-operations/001_engine_operations.sql) |
| Primary auctions, player sales and guild house refresh | House handlers in the generic operation API | [House auctions and sales](house-auctions/README.md) | [Auction storage](house-auctions/001_house_auctions.sql), [ownership evidence](house-auctions/002_house_ownership.sql) |

The guides contain apply/build/rollback commands, prerequisites, permissions and live acceptance procedures.
Guild and bank extensions are independent. Their LAAC/Lua consumers determine which extension is required.
The bank prerequisite does not enable house auctions on its own.

## Layout and engine variants

```text
patches/
  README.md                         # This index
  guild-runtime-refresh/README.md   # Guild extension installation
  engine-operations/                # Bank extension installation and SQL
  house-auctions/                   # House market installation and SQL
  forgottenserver-1.4.2/             # Version-specific diffs and source manifests
  forgottenserver-1.6/
  nekiro-1.5-8.6/
  tools/                            # Ignored local helpers; not distributed
```

The engine directories listed above contain `001-guild-runtime-refresh.diff` with `baseline.json` and
`002-durable-engine-operations.diff` with `operations-baseline.json`. Do not select a patch solely by client
protocol number or assume that custom forks match the recorded source checksums.

Patch locations are stable across extensions so operator `git apply` commands remain version-specific. All new
native source files are embedded in the diffs; no ignored templates or Python generators are needed to install them.
No original engine checkout is modified or deployed automatically. Preserve patch bytes as configured in
`.gitattributes` and rebuild the complete engine after application.

Each listed variant also ships `003-house-auctions.diff` and `house-baseline.json`, applied after `002`.
Each also ships `004-house-sales.diff` and `sale-baseline.json`, applied after `003` for player sales.
After the earlier house patches apply 006-house-rent.diff for durable rent and private-house repossession,
then 007-house-market-access.diff for in-memory access restrictions, startup checks and evacuation.
Apply 008-guild-house-repossession.diff after 007 for administrator-approved guild house rent repossession.
Apply 009-guild-house-premium-review.diff after 008 for administrator-approved premium repossession.
Apply 010-house-listing-fees.diff after 009 for native escrow and returns on paid private house listings.
Apply `011-item-shop-delivery.diff` after `010` for source-confirmed shop deliveries, including Premium Time.
Apply `012-outfit-look-types.diff` after `011` for sex-specific outfit and addon deliveries and in-game
confirmations of outfit, addon and mount deliveries.
See the [Item Shop guide](../../../docs/item-shop.md#delivery-and-recovery).
These patches extend the existing engine build and use the existing engine operation and ownership tables.
These native handlers do not automatically add a LAAC house driver profile for 1.4.2/1.6.

Local helpers, if present, live in `tools/guild-runtime-refresh/` and `tools/engine-operations/`. They are not part of
the repository and must not be required by installation instructions or repository tests. See each extension's
guide for available artifact checks and the distinction between boundary tests and full engine/live validation.

## Character login restriction reader

The 005 patch for each source profile adds a reader for `laac_character_login_restrictions` around world entry
and reconnection. The table is part of the full `integrations/tfs/shared/sql/001_bridge.sql` installation. The TFS
database user needs SELECT on it. The reader displays the selected row's message, or a default when the message
is empty. It does not change the core name-lock flow. This patch supplies the engine reader; the bridge for
TFS 1.5 downgrade by Nekiro (8.60) applies and releases restrictions using the account runtime installer. An
account-wide security hold takes precedence over a character-specific name strike. A bridge release removes only
the restriction identified in its command.
