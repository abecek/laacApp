# LAAC TFS Game Driver

## Requirements

The package requires PHP `^8.4.1` with PDO (`ext-pdo`). Connecting to a MariaDB or MySQL game database
also requires the `pdo_mysql` driver. The LAAC PHP container includes both.
See the [application requirements](../../../README.md#requirements) for the full extension list.

## Stock profiles

TFS 1.4.2 and 1.6 share the modern world and runtime contracts. TFS 0.4 rev. 3777 has its own world-scoped
readers, character lifecycle and Game Bridge handlers for guilds, wars, moderation and Item Shop deliveries. See [profile capabilities and installation](../../../integrations/tfs/stock-profiles.md)
for the scope of each profile and engine validation status.

## House catalog

The modern profiles (TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6) implement `houses.read.snapshot` through a replaceable
`TfsHouseReaderInterface` adapter. It reads the native `houses` table and optional `towns` names, without XML,
map access, Lua or the bank extension. Stock 1.x ownership IDs are character GUIDs. The 0.4 adapter also handles guild IDs when the engine uses guildhalls. The reader imports
acquisition/guild evidence when the native tables are installed. The transfer reader uses the confirmed command
ID to refresh affected guild houses. House purchase and resale capabilities require the
[native extension and Lua handler](../../../integrations/tfs/patches/house-auctions/README.md). See
[Houses](../../../docs/houses.md) for mode and installation rules.

## Character deletion

The modern profiles (TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6) implement `GameCharacterDeletionInterface` /
`characters.delete` through a replaceable `TfsCharacterDeletionInterface` adapter in its profile factory. It
owns `players.deletion` marker semantics and guarded source transactions, not the portal's retention/MFA/mail
workflow. The existing nonzero marker blocks normal source logins but does not kick existing sessions. FKs,
penalty issuers, guild/house ownership and online state must be verified before purge. See
[Delayed Character Deletion](../../../docs/character-deletion.md) for grants, unsupported-source behavior,
rollback/commit ambiguity and engine cooperation TODOs.

## Character creation

The modern profiles (TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6) implement `GameCharacterCreatorInterface` and
`characters.create`. It composes a replaceable `TfsCharacterCreatorInterface` with profile-owned safe starting
fields, database/JSON templates and equipment graph handling. Custom profile factories may supply the `creator`
argument rather than edit core code. Publish `--tag=tfs-character-creation` and configure private templates
before enabling the app feature. No arbitrary source player IDs/SQL are accepted from public forms. See
[Character creation](../../../docs/character-creation.md) for the JSON example, binary attributes, source
grants, account snapshots, visibility defaults and unknown-commit recovery. The example JSON catalogs reference
the application's local 64×64 starter previews in `public/images/starters`. JSON and database metadata support
`img_src_by_sex` female/male overrides with a shared `img_src` fallback; changing the form's sex radio
immediately selects the matching preview. The examples supply both variants. See that directory's README for
generator links and third-party artwork attribution; previews do not set player looktypes.

Two JSON catalogs are publishable: the default Rook example and `character-templates.four-vocations.example.json`
(standard unpromoted Knight/Paladin/Druid/Sorcerer, level 8). The alternate catalog is installed beside the default;
it becomes active only when selected by `json_path`. Town/spawn/equipment must be customized. Optional `description`
and local public `img_src` work in JSON and database definitions. Public choices return `GameCharacterTemplateData`,
not source rows; the form derives radio choices and a responsive 64×64 outfit/description preview from this metadata.

System Status also uses `GameCharacterCreationDiagnosticsInterface` for local configuration checks and explicit
read-only runtime probes. The package validator implements `TfsCharacterCreationValidatorInterface`, uses the same
creation profile/equipment rules and never inserts test characters or locks samples. Custom creators require a
matching validator; the default factory does not claim its built-in checks validate a replacement writer.
See [configuration diagnostics](../../../docs/character-creation.md#configuration-diagnostics) for limitations.

## Account bans

On the 1.x profiles, `GameBanSourceInterface::readAccountBanHistory()` reads a bounded set of `account_ban_history` rows and issuer names.
The source `expired_at` is the actual end/removal timestamp, not an original deadline. History joins active-ban sync
as read-only import; the read connection needs `SELECT` on the history table. LAAC retains imported archives after
source cleanup, deduplicates correlated local bans, and does not send historical notification emails.

The modern profiles (TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6) implement `GameBanSourceInterface` and advertise
`accounts.bans.manage`. Their `NekiroAccountBans` adapter independently reads `account_bans`, verifies account
identity and staff boundaries, and supports transactional direct writes through the configured runtime
connection when legacy `direct` mode is explicitly selected. SQL failures are translated to
`GameBanSourceFailureException`: a failed confirmation must never be interpreted as proof of rollback. Tutors
and senior tutors remain normal targets; protected account types/character groups are rejected. TFS 0.4 rev. 3777 supplies `LegacyAccountBans`, which reads the legacy active-ban and history views and writes the native `bans` table. See
[Game Account Bans](../../../docs/bans.md) for schema, moderator foreign keys, required grants, public flags,
and edge cases.

> [!IMPORTANT]
> **Do not delete the TFS moderator character configured in `GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID`.**
> In the source schema for TFS 1.5 downgrade by Nekiro (8.60),
> `account_bans.banned_by` and `account_ban_history.banned_by` reference `players.id` with `ON DELETE CASCADE`.
> Deleting that character also deletes the associated active bans **and ban history**, potentially allowing
> banned accounts to log into the game again. Protect this character from manual deletion and automated cleanup.
> Verify the foreign keys in the deployed database before changing or removing it; changing the configured ID
> does not update existing bans that still reference the old character.

TODO: add IP-ban support as a separate integration from account bans: verify each profile's source schema and IP
representation, then implement synchronization and dedicated admin impose/lift actions with audit and recovery.
An IP can be shared by unrelated users, so an IP ban must not automatically set their LAAC account status to `Banned`.
IP bans are not currently supported.

Bridge-backed ban writes are the default (`GAME_ACCOUNT_BANS_WRITE_MODE=bridge`). The profile's
`006_account_runtime.sql` and `account_runtime.lua` supply guarded ban changes, town-temple relocation and online
session removal, plus a separate administrative character kick without teleport or ban. Shipped Lua flags
`allow_ban_management` and `allow_character_kick` are true; the optional synchronous `enforce_external_bans` scan is
false. The LAAC kick feature defaults to enabled. Install the source integration and enable the separate master
`GAME_BRIDGE_ENABLED` switch before using
command-based actions. Direct SQL alone does not disconnect players. See
[runtime bans](../../../docs/bans.md#runtime-enforcement-and-administrative-kick) and
[source installation](../../../integrations/tfs/README.md#account-bans-and-administrative-kick).

This package is the official TFS integration for LAAC. It intentionally depends on the complete LAAC application and
implements contracts owned by LAAC core; it is not a standalone database abstraction library.

Package-owned interfaces live under `src/Contracts/` (`Laac\TfsGameDriver\Contracts`). Shared TFS implementations live
in `src/`, while profile-specific implementations live in `src/Profiles/<Profile>/`. Engine-neutral contracts owned
by LAAC core stay outside the package.

The package registers the stable `tfs` driver key and keeps all TFS-specific account table names, compatible password
hashing, schema requirements, and SQL outside core. LAAC core owns request orchestration, neutral links, operation
journals, configuration policy, and reconciliation.

Supported account profiles are:

- `tfs-0.4`;
- `tfs-1.4.2`;
- `nekiro-1.5-8.6`;
- `tfs-1.6`.

Profiles are explicit because similar TFS schemas can assign different meaning and defaults to the same columns. The
driver refuses an unknown or `auto` profile instead of guessing before a write.

### Character data capabilities

LAAC uses three independent readers for character synchronization (`characters.read.bulk`), the online list
(`online.read.snapshot`) and death history (`deaths.read.snapshot`). Each TFS profile maps its own schema to
these contracts. See the [compatibility matrix](../../../README.md#tfs-compatibility) for shipped support and
the [profile comparison](../../../docs/tfs-profile-expansion.md) for engine-specific mappings.

The following mappings describe the shipped readers for TFS 1.5 downgrade by Nekiro (8.60). The bulk reader pages by
`players.id`, selects only `id`, account identity, basic level/experience/vocation/sex fields, login/logout
timestamps, visibility markers, and profile-mapped skill/progress columns, then returns LAAC-owned character
DTOs. Zero timestamps become `null`, while a non-zero `players.deletion` timestamp makes the
source row non-visible. The profile defines an explicit public `players.group_id` allowlist of `1`, `2`, and
`3`; every other value is mapped as a privileged staff character. A distribution with different group semantics
requires a separate explicit driver profile. Bulk reads also map the verified skill columns and exact progress
values through `TfsCharacterSkillProfileInterface`; online reads do not fetch skills. Equipment and delta
synchronization are not part of this mapping. Online membership uses a separate snapshot capability.

`TfsHighscoreCatalog` provides standard TFS category definitions; profiles register only categories their readers
support. `TfsProfileRegistry` allows trusted providers to register custom profile factories and categories without
editing the package. `NekiroTfsProfileFactory` supports composition with replacement skill/schema contracts, while
`TfsCompositeSkillProfile` extends the standard skill set without copying it. Custom professions alone use the private
XML and aliases, not a new profile. See [Highscores](../../../docs/highscores.md) for complete operator and extension
instructions, top-200 configuration, and initial bulk synchronization.

`NekiroTfsOnlineSnapshotReader` captures one bounded `players_online`/`players` left join, then serves batches
from that captured result. It never pages the live MEMORY table across multiple source queries. Every item
shares an observation timestamp; source changes after capture belong to the next run. An orphan membership row
or invalid character fails validation instead of publishing a partial list. The query uses the existing
character column allowlist and `TfsCharacterRowMapper`; no credentials are selected. No game writes, explicit
table locks, or additional database privileges are required. Schema inspection checks `players_online.player_id`
as well as the existing account/player requirements.

`GAME_WORLD_ADVANCED_MAXIMUM_ONLINE_CHARACTERS` defaults to 50,000 (valid range 1–100,000). The source reads up to
that limit plus one and rejects a snapshot that exceeds it. Memory use grows with the cap, so choose an online-player
limit that fits the PHP memory budget. Snapshot rows are buffered only for the current reader
instance and released after its terminal batch; a new run captures again.

The death reader uses `player_deaths` and ranks the global and per-victim windows in one SELECT without assuming a source death ID. Schema
inspection checks the five required columns. Death reads do not require XML, write to TFS, or join
`guildwar_kills`. See [Character Death History](../../../docs/deaths.md) for bounds and deployment checks.

Vocation configuration is indexed by the literal profile key under `game-vocations.profiles`. Profile identifiers
contain dots and must not be interpreted as nested configuration paths.

`TfsCharacterBulkReader` depends on package contracts for character-schema semantics and public vocation
presentation. The classes under `src/Profiles/Nekiro` supply the verified implementation. New TFS variants must
use a separate directory under `src/Profiles` and implement the contracts instead of adding conditionals to the
reader. Each driver instance for TFS 1.5 downgrade by Nekiro (8.60) receives a fresh profile-scoped catalog and
policy graph, preventing cached XML or alias configuration from being shared across resolved drivers.

The reader normalizes `players.sex` values `0` and `1` to the driver-neutral keys `female` and `male`; other values map
to `unknown`. LAAC localizes those keys at presentation time instead of exposing engine integers.

The profile for TFS 1.5 downgrade by Nekiro (8.60) resolves `players.vocation` through the game server's own
`vocations.xml`. Copy that file to this private, non-web-accessible application path before schema inspection or
character synchronization:

```text
storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/vocations.xml
```

The similarly named `vocations_original.xml` may be retained as an operator reference, but the driver never reads it.

The driver accepts only a bounded XML document without a document type declaration. It requires unique non-negative
vocation IDs, non-empty names, and valid `fromvoc` references. Promotion chains resolve transitively to a
self-referencing root, while dangling references and cycles fail closed. This supports classic promotions, additional
base vocations such as Monk, non-contiguous custom IDs, and vocation `0` for characters without a chosen vocation.

Open-source defaults contain no installation-specific aliases. Operators may configure technical source vocations with
`TFS_PUBLIC_VOCATION_ALIASES`, for example `20:12,21:12,23:12`; every source and target ID must exist in the active XML.
The resolved public name and filter group are published into LAAC's read model, so public requests never parse the XML.
After replacing the file or changing aliases, run a complete character synchronization to refresh those snapshots.

Account lookup, bulk account enumeration, and schema inspection use the read-only `game` connection. Provisioning and
credential changes use the separately authenticated `game_runtime` connection and local engine-database transactions.
Callers must not invoke these classes directly from HTTP/UI code; resolve capabilities through LAAC's application
workflows.

The driver declares `accounts.read.bulk` for operator-driven reconstruction import. Enumeration pages by a keyset on
`accounts.id`, never an offset, and selects only the identity and privilege columns — credential columns are excluded.
Addresses are reported exactly as the engine stores them, and a blank address becomes `null`, because TFS schemas
enforce no email uniqueness and preserve whatever case and padding was submitted.

Account-level privilege maps per profile:

| Profile | Column | Privileged for reconstruction |
| --- | --- | --- |
| `tfs-0.4` | `group_id` | Above `1` |
| `tfs-1.4.2`, `tfs-1.6` | `type` | Above `1` |
| `nekiro-1.5-8.6` | `type` | `4` and above (Gamemaster, Community Manager, GOD) |

In TFS 1.5 downgrade by Nekiro (8.60), Tutor (`2`) and Senior Tutor (`3`) follow normal account reconstruction.
Their character groups also remain eligible for public profiles and rankings. For `tfs-0.4`, the account rule is
a safe default rather than a guarantee: several 0.4 forks grant game-master powers through `players.group_id`
and leave the account row at `1`, so account-level detection cannot see them.

The driver supports LAAC's optional pre-verification login block. Pending registrations receive a 40-character
credential beginning with `!`, which cannot equal the lowercase hexadecimal SHA-1 generated by supported TFS login
servers. Password-confirmed email activation replaces it with the normal SHA-1 through the standard password-update
capability.

See [Game account integration](../../../docs/game-account-integration.md) and
[Game driver architecture](../../../docs/game-driver-architecture.md).

## Guild capabilities

The three modern profiles declare `guilds.read.snapshot`, `guild_wars.read.snapshot`,
and `guilds.create` through application contracts. Its profile adapters implement package
`TfsGuildReaderInterface`, `TfsGuildCreatorInterface` and `TfsGuildAuthorityInterface`; other profiles can
provide different schema/authorization adapters without changing UI. Readers normalize complete bounded
snapshots in a source transaction. Runtime creation revalidates the offline founder, uses one source transaction
and coexists with the standard default-rank trigger. Leadership is the source owner ID, vice authority is rank
level 2; custom labels do not grant authority. The creator contracts also expose a read-only eligibility preview
for My Account. The profile reuses its write-time predicates without opening a transaction or changing source
data; creation still rechecks under locks. Recruitment preflight implements
`GameGuildRecruitmentEligibilityInterface`, delegating through `TfsGuildRecruitmentEligibilityInterface` to the
profile's read-only candidate/account check. Both invitations and applications use current source level/premium
and expected ownership. Custom profiles can inject their own adapter through the profile factory; do not apply
founder-only rules or require offline status merely to send a request. The authority contract also returns
current roles keyed by individual character ID, scoped to verified linked accounts and the guild's source
creation identity. Recruitment uses this map for the explicit sender/cancelling character selection; aggregate
account authority must never be assigned to every owned character. Deleted, deletion-pending, privileged and
currently banned source characters cannot authorize these actions.

The modern profiles (TFS 1.4.2, TFS 1.5 downgrade by Nekiro (8.60), and TFS 1.6) implement `GameBridgeProviderInterface` with a generic SQL
transport. Operator-installed [Lua/SQL handlers](../../../integrations/tfs/README.md) supply offline guild
admission through one atomic idempotent CALL and durable acknowledgement, without core changes.
`004_guild_member_change.sql` and its profile Lua handler also support offline Leave/Kick and member/vice-leader
rank assignments with source role, expected-state and war guards. Snapshots remain independent of bridge setup.
Runtime v2 handlers refresh online players through the native extension; rank-definition edits remain
unavailable. War handlers require `010_guild_wars.sql` and the
[death hook](../../../docs/guild-war-death-hook.md). When its ledger exists, war snapshots include the immutable
terminal receipt used by LAAC to verify earlier outcomes independently of command acknowledgements. See
[member management](../../../docs/guild-member-management.md).

`GameGuildLifecycleReaderInterface` delegates complete current source/member/ban observations and acknowledged
join times through injectable package `TfsGuildLifecycleReaderInterface`. The profile's lifecycle adapter never invents
membership dates for old imports. `005_guild_lifecycle.sql`, `online.lua` and `guild_lifecycle.lua` support offline
leadership transfer, permanent-ban succession and delayed dissolution; the shared online helper is also required
by admission/member handlers. Admin intervention is an explicit source-side capability opt-in. See
[installation](../../../integrations/tfs/README.md) and [lifecycle rules](../../../docs/guild-leadership-and-deletion.md).
