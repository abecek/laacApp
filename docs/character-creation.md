# Character Creation and Public Visibility

See [Delayed Character Deletion](character-deletion.md) for lifecycle locks, source login blocking, slot retention,
support-only cancellation, scheduled purge and owner notifications. Pending characters still count toward creation limits.

## Setup

```bash
bin/artisan migrate
bin/artisan db:seed --class=AdminPermissionSeeder
bin/artisan vendor:publish --tag=tfs-character-creation
```

The publish tag installs `config/tfs-character-creation.php`, the private Rook starter JSON at its default path,
and a separate four-vocation example beside it. Only the file selected by `json_path` is read at runtime.
Existing files are preserved unless `--force` is explicitly supplied; do not force-publish over server-specific data.
Configure the published starting town/spawn/equipment and then enable `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_CREATION_ENABLED=true` in `.env`.
Refresh the configuration cache and restart long-running processes after configuration/code changes. Creation stays
disabled by default because town/spawn/equipment must be selected for the actual server. My Account shows a
**Create character** link for a verified user with an active compatible game link. The private form is localized and
uses the existing theme/mobile shell. One starter is selected automatically; multiple starters expose radio choices.
Sex has no default selection and must be explicitly selected through radio buttons, even with a single starter.
When multiple starters are available, their radio controls remain disabled until a valid sex is selected. No outfit
preview or creation submission is enabled before that selection. Missing/out-of-range sex is also rejected by the
application action before a creation journal or source write, including tampered Livewire submissions.
Switching between valid sexes preserves the chosen starter and updates its image; clearing the selection disables
starter controls and creation again. Choosing a starter updates its optional description/outfit preview without
submitting the form. The preview sits beside choices when space permits and below them on narrow screens.

Core settings in `config/game-character-creation.php`: 10 characters per account and three creation requests per
minute per user. The source enforces capacity under the account lock; reaching it produces a specific message with
the configured maximum, even if LAAC's character projection is incomplete. Characters awaiting deletion occupy slots
until physically removed. Other source rejections retain a sanitized generic error.
Names require at least four ASCII letters (A–Z/a–z), excluding spaces from that minimum, and at most
29 total characters by default. Set `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_MAX_CHARACTERS_PER_ACCOUNT` (default 10),
`GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MIN_LETTERS` (4) and `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MAX_LENGTH` (29) in `.env`.
These feed `maximum_per_account`, `name_minimum_letters` and `name_maximum_length` in the configuration file.
Both name limits must be integers from 1 to 255, with minimum no greater than maximum. Match the maximum
to the deployed engine/client. Each word independently requires at least three letters, and at most four single ASCII
spaces are allowed (five words). `Sir Aldor` is valid; `AA BB C D` is not. Ordinary leading/trailing spaces are trimmed
before validation and request fingerprinting. Interior double spaces are rejected, not collapsed. Digits, punctuation,
accented/non-Latin letters, tabs, newlines and invisible whitespace are rejected. The frontend uses the same generated
pattern and lengths as the backend, trims edge spaces on blur/Enter, and displays a localized dynamic hint.
The form disables native browser validation popups; name, sex and starter errors use the themed Livewire error panel.
Server validation remains authoritative; malformed name configuration fails closed and appears in System Status.

`name_forbidden_fragments` in the same file defines literal ASCII substrings, matched anywhere in the normalized
name without case sensitivity. Defaults are `god`, `gamemaster`, `tutor` and `admin`. Thus `God Piotrek`, `GOD Piotrek`,
`Tutor Piotr` and `Verygodlike` are rejected; `god` also blocks `Godric`. Choose terms carefully to avoid false positives.
Set `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_RESERVED_FRAGMENTS="god,gamemaster,tutor,admin"` in `.env`; separate terms with
commas (edge spaces around terms are trimmed). An empty value disables the list; fixed reserved route names remain
blocked. Entries contain ASCII letters
and optional single internal spaces, at most 64 characters each and 100 entries total. Regex syntax/empty entries are
rejected. Backend errors say the name is reserved; the browser pattern includes the same case-insensitive exclusions.
Edit these options in **System Settings → Game Accounts & Characters → Character creation and deletion**.
The values in `.env` supply the deployment fallback. See [Application settings](settings.md).

My Account places **Create character** below the character list on the right, including an empty list when eligible.
At or above the configured capacity, the dashboard renders a disabled grey button instead of a link. Pending deletions
still occupy slots. This local UI hint does not replace authoritative source enforcement when opening/submitting a form.
Each row has an accessible expandable action button in a fourth column. Its ordered entries are **View**, **Set Avatar**,
**Set Background**, then **Delete**. View links to the public profile only when publicly available; otherwise it is
disabled. Avatar/background entries open the private [image upload modal](character-images.md), with owner removal
and permission-controlled admin moderation. Delete opens the confirmed delayed
deletion flow when allowed; see [Character deletion](character-deletion.md). The creation form uses the standard
**Back** link styling and returns to My Account.
Public route names are reserved case-insensitively.
Every submit rechecks Active status, verified email and the current source-compatible link. TFS checks identity,
current account bans (including unsynchronized bans), name uniqueness and account limit under an account row lock.
The limit counts all source player rows, including pending/deleted players. A credential-read-only link does not
implicitly disable the separately enabled creation feature: `credentials_managed` governs passwords/emails only.

### Configuration diagnostics

**Admin → System → System Status → Game accounts → Character creation** displays feature enablement separately
from configuration validity. Disabled creation can still have valid settings prepared for activation. Initial checks
inspect local settings/files only: positive account/request limits, driver support, template mode/catalog, sample IDs,
optional description/image metadata, and (in JSON mode) starting fields, equipment/container graph, storage and spells.
The private JSON at `json_path` is inspected, not the package's publishable example. Missing/empty catalogs are errors.

A super admin can click **Validate TFS configuration** to run a SELECT-only probe through the runtime connection used
for creation. It checks required source tables/columns, sample existence and starter data in database mode, and
starting town existence in either mode. It never inserts a test player, starts a transaction, acquires a sample row
lock or changes game data. The probe works while creation is disabled and has a ten-second per-admin cooldown.
Other admins with `system.status.view` can see local results but cannot invoke the remote probe. Results remain on
the current page until reload; recheck after changing configuration or source data. Errors never show passwords,
DSNs, file contents or raw SQL/exception details.

**Passing checks do not guarantee creation will succeed.** SELECT-only diagnostics cannot prove INSERT grants,
transaction support, map tile validity or engine item/container semantics. Verify these and perform an actual creation
test on the target server before enabling public creation. Name availability, account limits, identity and active
bans are checked per request, not globally by this diagnostic.

Driver extensions can implement `GameCharacterCreationDiagnosticsInterface`; TFS composes its validator through
`TfsCharacterCreationValidatorInterface`. A replacement creator must supply a matching validator instead of reporting
the built-in writer's configuration as valid for a custom write path.

## Template sources

The two sources select the same profile-approved starting fields. The operator, not the public user, chooses the
source mode and available starter definitions. The vocation XML supplies labels, not the selectable starter list.
Vocation 0 and custom vocations are supported. Missing skills default to 10; explicit 0–9 values are allowed.

### Database

```php
return [
    'mode' => 'database',
    'database_templates' => [
        'rook' => ['label' => 'Rook', 'player_id' => 123],
        'knight' => [
            'label' => 'Knight', 'player_id' => 124,
            'description' => 'A resilient melee fighter.',
            'img_src' => '/images/starters/knight.gif',
        ],
    ],
    'copy_storage_keys' => [1000, 1001],
    'copy_spells' => false,
];
```

Use dedicated offline sample characters. Hide samples in TFS or through the LAAC visibility controls. The source
player row is locked while reading the sample; do not let the engine modify sample equipment concurrently.
Stats, skills, vocation, appearance, town and position are copied through an allowlist. The new account/name/sex
are assigned explicitly, `group_id` is always 1, and standard citizen outfits follow the selected sex. Custom outfits
remain operator-defined. Do not copy guilds, houses, money, depots, penalties, condition effects, VIPs or login history.
Optional MyAAC-style columns keep schema defaults; `create_date` is set to now when the column exists.

Complete `player_items` equipment is copied to the new `player_id`, preserving `pid`/`sid` container relationships
and binary attributes. Storage defaults to none and is copied only for listed keys. Spells require `copy_spells=true`.

### JSON

The EK application configuration reads the versioned catalog at
`packages/laac/tfs-game-driver/resources/character-templates.none-ek.example.json`.
It defines one level-1 Rook starter with vocation 0. Deploy the file with the application and refresh the Laravel
configuration cache to use it.

The standalone TFS package defaults to `storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.json`.
The publish command installs `packages/laac/tfs-game-driver/resources/character-templates.example.json` at that path.
The example's town/coordinates are illustrative and must be checked against your map.

The second package example is `packages/laac/tfs-game-driver/resources/character-templates.four-vocations.example.json`.
Publishing installs it as
`storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.four-vocations.json` without changing the active
catalog. To select it, set the published configuration to:

```php
'mode' => 'json',
'json_path' => storage_path('app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.four-vocations.json'),
```

This example defines Knight 4, Paladin 3, Druid 2 and Sorcerer 1, matching the standard Nekiro vocation XML, **not custom
server vocation IDs**. All start at level 8, 4200 experience, 185/185 HP, 35/35 MP, magic level 0 and all seven skills 10.
HP/MP reflect seven no-vocation level gains (+5 each) before choosing a mainland vocation. Equipment starts empty
(`items: []`) for operator customization. Set town/spawn/equipment for the actual server before using it; the example
references bundled 64×64 PNG previews in `public/images/starters`. Existing catalogs/configuration are never replaced
without explicit `--force`.
Refresh the configuration cache after selecting a different path.

The document has `version: 1` and a `templates` object. Each keyed definition supplies:

- `label`: display text;
- `description`: optional plain-text preview, at most 2000 characters; omit or use `null` when unnecessary;
- `img_src`: optional local public asset path for a 64×64 outfit preview; omit or use `null` for the theme fallback;
- `img_src_by_sex`: optional `female`/`male` map of local preview paths, overriding `img_src` for the selected sex;
- `player`: approved starting stats including `vocation`, `town_id`, and `posx`/`posy`/`posz`;
- `items`: root entries with `slot` (1–10), `itemtype`, `count`, optional `attributes_base64`, and nested `contents`;
- `storage`: explicit numeric key/integer value pairs; `spells`: an explicit list of spell names.

The bundled rook and four-vocation examples use `/images/starters/rook.png`, `knight.png`, `paladin.png`, `druid.png`
and `sorcerer.png`, with corresponding `*-female.png` variants. The bundled catalogs configure both sexes.
Preview assets and generator links/third-party attribution are in `public/images/starters/README.md`.
Selecting sex updates the preview through Livewire without creating a character. For a custom preview, put the file
in `public/images/starters` and set its `/images/starters/...` path.
Do not put a private filesystem path here: the browser must be able to
read the image as a public asset. PNG, GIF, JPEG, WebP and AVIF are accepted; paths are bounded to 512 characters.
Remote/protocol-relative URLs, SVG/data/script URLs, traversal, encoded paths, queries and fragments are rejected.
The form renders images at 64×64 with aspect ratio preserved. Description text is escaped, not interpreted as HTML.
Labels/descriptions pass through Laravel translation lookup; custom text without a translation uses its original value.
Optional description/image fields also work inside `database_templates` without reading the sample to render the form.
The sex-specific map also works in database mode. Example metadata:

```json
"img_src": "/images/starters/knight.png",
"img_src_by_sex": {
    "female": "/images/starters/knight-female.png",
    "male": "/images/starters/knight.png"
}
```

Only `female` and `male` keys are accepted; every value uses the same local-image validation as `img_src`.
Missing overrides fall back to the shared `img_src`, then the theme placeholder if no shared image exists.
They never fall back to the opposite sex's override. Older string-only `img_src` configurations still work for both
sexes. This metadata controls previews only; the driver/profile controls the actual created character's sex/appearance.
Presentation is returned through `GameCharacterTemplateData`; source sample IDs, stats and equipment stay private.

The writer allocates item references for nested JSON containers. Binary attributes use strict base64, never PHP
unserialize. Files are trusted operator configuration, never public uploads or SQL/PHP. Limits: 1 MiB JSON,
100 templates, 200 equipment nodes, 10 container levels, 65,535 binary attribute bytes per item. Duplicate slots,
broken parent references and cyclic item graphs reject the whole transaction.

Use only valid engine item IDs/container types and reusable attributes: do not include globally unique item IDs,
personal ownership or quest state. The engine's binary item semantics cannot be inferred from SQL alone. The source
`towns` ID must exist and coordinates must fit protocol bounds, but only the operator can verify the map has the town
and a suitable tile. No EK-specific spawn is installed as a universal default.

## Runtime and recovery

LAAC first commits a durable `game_character_creation_operations` intent with a submission UUID and an owner/input
fingerprint. It then locks/rechecks the portal user/link and writes player, equipment, selected storage and spells
in one TFS transaction. All public values are SQL-bound; identifiers come only from trusted driver/profile code.
Both game connections must point to the same authoritative database. Use InnoDB and narrowly scoped SELECT/INSERT
grants on accounts, bans, towns, players, player_items, and configured storage/spell tables; no TFS schema changes
are installed. External tools that ignore the account lock cannot be guaranteed to observe LAAC's character limit.

After confirmed creation, all characters/skills of that account are immediately read and atomically published under
the shared character sync lock. Missing detection is restricted to the same account/source. Global checkpoints and
other accounts are untouched. Periodic sync remains necessary for engine changes and rollback reconciliation.

| Outcome | Behavior |
| --- | --- |
| Known source rejection | `failed`; safe form error and fresh submission key. No partial equipment/player commit. |
| Confirmed source insert, failed/busy local sync | `game_committed`; the page explicitly says the character exists. Repeating the same submission retries only the read/publication. |
| Source timeout or local commit failure after source write | Durable intent becomes `review` where possible. No insert is replayed; operator verification is required. |
| Reused submission with a different user/input | Rejected; another user's operation is never adopted. |
| Successful duplicate submit | Account refresh without a second source insert. |
| Failed source read/publication | Previous local projection retained; no compensation deletes a committed TFS character. |

Manual read-only repair, even with public creation disabled:

```bash
bin/artisan game:sync:account-characters 17
bin/artisan game:sync:account-characters 17,20,25
```

The argument is a LAAC user ID or comma-separated positive IDs (quote the argument if it includes spaces).
The entire list is validated before any sync, duplicates are processed once, and each account runs independently.
Missing links or failed syncs do not stop later IDs; the command exits nonzero if any account fails.
The original submission can finalize a known committed operation after repair.
For `review`, inspect the journal and source account/name before any manual action. A coincidentally matching name
is not proof of LAAC ownership; ambiguous operations are not automatically adopted. Notifications/cron are not used
to perform character creation. TFS remains authoritative for subsequent character state.

## Visibility

`game_characters.visible` remains game-owned. New `public_visible` is LAAC-owned; public reads require both flags,
an ordinary group and a nonmissing source. Hidden profiles return the normal not-found response. Private My Account
and admin ownership views do not filter on `public_visible`.

First publication initializes existing/new rows: Nekiro account types 1–3 default public, types 4+ default hidden,
including their ordinary characters. Protected character groups also default hidden. `public_visibility_initialized`
prevents later syncs from overwriting the setting; an explicit admin edit initializes it immediately. An ordinary
character on a staff account can be explicitly made public, but staff-group/source-hidden characters remain blocked.
Unlike the old visibility policy, staff account membership now affects the initial setting, not a permanent prohibition.

**Public Users → View → Game Characters** exposes the toggle. Changes require `public.users.view` and
`game.characters.visibility.manage`, and are atomically logged in `game_character_visibility_audit`. No TFS fields
are edited. The **Has non-public characters** user-grid filter tests for any scope-matched hidden character; the
negative option includes users without characters. Bulk/account refresh never overwrites initialized overrides.

## Extension and tests

Core uses `GameCharacterCreatorInterface` and `characters.create`. Package behavior is composed through
`TfsCharacterCreationProfileInterface` (safe fields/defaults) and `TfsCharacterCreatorInterface` (replaceable source
writer). Nekiro composition is under `Profiles/Nekiro`; other profiles can replace the writer for different tables,
item formats or identity rules. MyAAC is a functional reference, not copied implementation.

Tests use fake drivers and isolated source databases, not the operator's live game DB. Functionally verify both sexes,
every template, equipment/container contents, spell/storage initialization and map spawns on the target engine before
enabling creation. Exercise duplicate clicks, source bans, limits, stale sessions, sync failures, and visibility after
bulk/account refresh. Keep the existing account-ban protections and audit intact.
