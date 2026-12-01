# Public Character Highscores

`/highscores` ranks public characters from the local application database. Locale variants use the same categories,
filters, and pagination. No public ranking request opens the game database, resolves a source driver, or parses XML.

## Categories and operator configuration

The active driver/profile registers an engine-neutral category catalog through `GameHighscoreRegistry`. Profiles
without a registered catalog retain Level only. The shared TFS catalog defines Level, Magic Level, Fist
Fighting, Club Fighting, Sword Fighting, Axe Fighting, Distance Fighting, Shielding, and Fishing. Only the
profile for TFS 1.5 downgrade by Nekiro (8.60) currently registers the full standard catalog; other TFS versions
do not inherit unverified skill support.

Configure the global public ceiling independently from synchronization:

```dotenv
GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_MAX_RESULTS=200
GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_PER_PAGE=50
```

The ceiling accepts 1–100000 and applies to each category **after** character eligibility and vocation filtering.
For example, filtering Druid produces the top 200 druids, not just druids already in the global top 200. All source
characters and supported skills are still synchronized. Page sizes remain 25/50/100. The paginator total is capped;
the final page may contain fewer rows, and requests cannot retrieve positions above the ceiling.

`config/game-highscores.php` optionally selects categories and their order for a literal driver/profile key:

```php
'profiles' => [
    'tfs' => [
        'nekiro-1.5-8.6' => [
            'categories' => ['level', 'magic_level', 'sword', 'distance'],
            'default_category' => 'level',
        ],
    ],
],
```

Omit `categories` to use all categories supported by the profile. Omit `default_category` to use the first enabled
category. Empty lists, duplicate keys, unsupported keys, and disabled defaults fail configuration validation after
service providers boot. Category labels are translation keys; custom labels should be supplied in EN/PL/BR JSON.
Changing the enabled list does not require reimporting already synchronized skill values. Rebuild or clear cached
Laravel configuration after changing deployment settings.

## Values, visibility, sorting, and pagination

Rankings always sort descending; there is no visitor-configurable direction or arbitrary SQL column input.
Level uses experience as an internal descending tie-breaker. Skills use their optional exact progress value
(`*_tries` or `manaspent` in this profile) descending; unavailable progress sorts after known progress. Remaining ties use
normalized name and external character ID in ascending order. Positions are sequential, including across pages.
Only level or the selected skill value is displayed, never internal progress or experience.

Standard Tibia skills often start at ten, but LAAC accepts non-negative values including zero and five. An absent
skill is not zero: a character without an observed value is excluded from that skill category. Characters without
a vocation remain eligible; the XML-derived None group can be filtered normally. Ordinary characters on privileged
or unreconstructed accounts remain public. Hidden, staff, and source-missing characters are excluded.

`category`, `vocation`, `per_page`, and `page` survive locale navigation. Category/filter/page-size changes reset to
page one. Unknown visitor categories fall back to the configured default; application queries reject unknown keys.
Filtered and paginated variants remain noindex with the base ranking URL canonical. The SQL query binds category
keys as values, uses only fixed local sort columns, and counts at most the configured result ceiling.

The language form reads current allowlisted URL parameters at submission time so Livewire filter changes do not
reuse the menu's initial URL. Its dependency-free frontend regression can be run with:

```bash
docker compose run --rm node node --test tests/Frontend/highscore-locale-target.test.js
```

## Synchronization and publication

After migrations, populate the skill read model with a complete bulk sweep:

```bash
bin/artisan game:driver:schema-check
bin/artisan game:sync:characters --mode=bulk --dry-run
bin/artisan game:sync:characters --mode=bulk
```

The profile for TFS 1.5 downgrade by Nekiro (8.60) reads allowlisted skill columns in the existing paged SELECT,
not one query per character. Source access uses the SELECT-only `game` connection. Publication stores normalized
rows in `app.game_character_skills`, indexed by skill/value/progress, with a local foreign key to
`game_characters`. Exact progress is `DECIMAL(39,0)`, never float.

The character staging row carries its observed skill set. Parent characters, skill replacements, and checkpoint
publication commit in the same app transaction. A failure preserves the previous projection and checkpoint; failed
staging is cleaned. Duplicate keys, negative/malformed values, and invalid progress fail validation before publication.
An observed empty skill list removes old skills; null means skills were not observed and preserves them. Skill-only
changes contribute to the updated-character counter. Dry-run performs validation/comparison without durable writes.
Online snapshots neither fetch nor update skills. Before the first successful skill bulk, skill rankings are empty.

## Custom OTS extensions

Use configuration and a private `vocations.xml` for custom professions that retain the existing storage and XML
semantics. XML-defined IDs, promotions, and optional public aliases do not require a new profile or package.

For custom skill columns or different character semantics, register a custom profile from trusted service-provider
code. `TfsProfileRegistry` accepts a safe unique key, a lazy driver factory, and supported categories. It rejects
duplicate registrations and factories returning a different profile key. Public catalog reads never invoke factories.
The built-in `tfs` driver key remains unchanged. No environment variable accepts arbitrary implementation class names.

For a server running TFS 1.5 downgrade by Nekiro (8.60) with a custom alchemy skill, register this composition
in the provider's `boot()`. The example omits imports.

```php
$profiles->register('my-ots', fn (): TfsGameDriver => app(NekiroTfsProfileFactory::class)->create(
    'my-ots',
    new TfsCompositeSkillProfile([
        new NekiroTfsCharacterSkillProfile,
        new TfsColumnSkillProfile(['alchemy' => ['skill_alchemy', 'skill_alchemy_tries']]),
    ]),
), [...app(TfsHighscoreCatalog::class)->categories(), new HighscoreCategoryData('alchemy', 'Alchemy')]);
```

Inject `TfsProfileRegistry $profiles` into the provider's `boot` method. Register the provider in
`bootstrap/providers.php` or through Composer discovery. Set `GAME_DRIVER=tfs`, `GAME_DRIVER_PROFILE=my-ots`, and
configure `game-vocations.profiles['my-ots']` with the private XML path and optional aliases. Operator highscore
selection belongs under `game-highscores.profiles['tfs']['my-ots']`. Use literal indexing for dotted profile keys.

`NekiroTfsProfileFactory` can also receive a replacement `TfsCharacterSchemaProfileInterface`; it explicitly
reuses the account schema for TFS 1.5 downgrade by Nekiro (8.60). Do not reuse it for an incompatible account
schema. A skill adapter implements `TfsCharacterSkillProfileInterface` and may replace the column mapper for
different layouts. Keep reads batched; do not introduce one source query per character. The registered catalog
must match the skill keys actually emitted.

A custom profile may live in application code or a small Composer extension package; no fork of the official TFS
package is required. A different engine/transport or fundamentally incompatible integration warrants a separate
driver package, rather than pretending it is just a TFS profile. New profiles still require schema checks, account
workflow review, and integration tests before enabling writes in a real deployment.

## Native database regression

The opt-in test below creates a uniquely named disposable database in the local MariaDB service, applies real app
migrations there, and inserts 10000 fixture characters. It verifies exact unsigned-64-bit progress ordering and
the top-200 pagination ceiling. It drops only its owned test database afterwards; configured app/game data is untouched.

```bash
docker compose exec -T -e LAAC_TEST_MARIADB_HIGHSCORES=1 php-fpm \
    php artisan test tests/Feature/SkillHighscoresMariaDbTest.php
```

The credentials default to the development Compose root account. Custom local setups can provide the existing
`LAAC_ONLINE_MARIADB_HOST`, `LAAC_ONLINE_MARIADB_USER`, and `LAAC_ONLINE_MARIADB_PASSWORD` overrides. Never point
this test at production. The normal test suite skips it; it is a correctness regression, not a throughput benchmark.
