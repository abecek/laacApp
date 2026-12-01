# Character Death History

Recent deaths is available at /characters/deaths and its localized equivalents. The default sidebar places it
directly below Highscores. If a custom sidebar is configured in Filament, place the characters.deaths system
route after Highscores there; deployment does not overwrite editor-managed items. Public character profiles
also have a Recent deaths section. Both use the same local projection and do not open the game database.

## Read model and visibility

The profile for TFS 1.5 downgrade by Nekiro (8.60) declares `deaths.read.snapshot`. It reads the allowlisted
player_deaths columns player_id, time, level, killed_by, and is_player. It does not need the vocation XML to
read deaths. The published view shows the time in UTC, victim, level at death, and the final attacker. It does
not derive a solo kill, add a second attacker from mostdamage_by, or combine this data with guildwar_kills.

The snapshot retains the union of the newest global events and the newest 20 per victim. Older rows
can appear when they still belong to either window; there is no seven-day cutoff. The published table is
a rolling view of retained source history, not an archive of events removed by TFS. Each source row appears
once in the union even when included in both windows. Identical events and events in the same second
are not deduplicated. Local row IDs are not durable source event IDs and may change on publication.

The victim is resolved by external character ID, compatible driver/profile, and current public visibility.
Unimported, hidden, privileged, and source-missing victims are excluded from public results. The source
global cap applies before these filters, so the visible count can be smaller. There is no local character
foreign key blocking ingestion before a character is imported.

The source schema for TFS 1.5 downgrade by Nekiro (8.60) identifies PvP attackers by name. A link appears only
when the name resolves unambiguously to a currently public character in the compatible local projection.
Unknown, hidden, and ambiguous PvP names are shown as Player without a link or raw source name. A current name
match does not prove historical identity after a rename or reuse. Both death views show the same cause badges. A
named non-player killer is shown as a monster with escaped plain text. The engine records a last hit without a
creature as `field item`. The portal shows this as an environmental field effect without inferring fire, poison,
or another damage type. An empty non-player cause is shown as unknown.

The global page uses the shared Livewire paginator with 50 results per page. A profile shows 8 by default
from its own retained window. Changing the display limit does not require a sync. No compatible successful
snapshot is distinct from a successful empty history. A failed synchronization preserves the previous
publication. Filtered/page query variants are noindex; the localized base route is canonical.

## Sync and configuration

Apply app migrations, seed SeoPageSeeder, and refresh cached configuration before running the scheduler
with the new deployment. Run the schema check and a manual dry run to verify source connectivity and cost.
The SELECT-only game identity needs access to player_deaths. LAAC does not write game data or indexes.

    bin/artisan migrate
    bin/artisan db:seed --class=SeoPageSeeder
    bin/artisan game:driver:schema-check
    bin/artisan game:sync:deaths --dry-run
    bin/artisan game:sync:deaths
    bin/artisan game:sync:status

Settings in config/game-deaths.php:

| Setting | Default | Meaning |
| --- | --- | --- |
| `GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED` | `true` | Schedule only when the selected driver supports death snapshots |
| `GAME_WORLD_ADVANCED_DEATHS_SYNC_SCHEDULE` | `*/5 * * * *` | Cron expression for the Laravel scheduler |
| `GAME_WORLD_ADVANCED_DEATHS_SNAPSHOT_LIMIT` | `1000` | Source global window, 1–10000; apply on the next sync |
| `GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_DEATHS_LIMIT` | `8` | Public profile display limit, 1–20 |

The reader derives global and per-victim ranks in one source statement. It does not assume a reliable
timestamp cursor. The union has a safety ceiling of 250000 rows; exceeding it fails closed instead of
publishing partial history. The read may scan and sort the full source table despite the output ceiling.
An optional local MariaDB regression uses 210000 fixture events for 10000 victims and reads/maps the 200000
retained rows in about 4.2 seconds on the development environment. EXPLAIN reports full scans. This excludes
remote transport and app staging/publication, so measure those costs on your own deployment and adjust the
interval if needed. Run the local test with:

    docker compose exec -T -e LAAC_TEST_MARIADB_DEATHS=1 php-fpm \
        php artisan test tests/Feature/NekiroDeathsMariaDbTest.php

The test creates and drops only its own uniquely named disposable database. It is skipped in the default suite.

The sync uses the deaths dataset lock and journals normal runs in game_sync_runs. Rows stage in
game_character_death_sync_staging_rows. One app transaction replaces game_character_deaths, records the
checkpoint, and completes the run. Rows reported as created are rows in the replacement snapshot, not a
count of newly observed unique deaths. Logs use the existing game sync channel without raw names or source
queries. Dry-run validates the same source stream but does not write a run, staging rows, or checkpoint.
Use REPEATABLE READ on app so checkpoint and row reads see the same publication.

Guild-war events use the independent `guild_wars` snapshot described in [Guilds and guild wars](guilds.md). In
TFS 1.5 downgrade by Nekiro (8.60), `guildwar_kills` stores its own ID and the war ID. It has no death ID, so
LAAC keeps the two histories separate.
