# Deployment Notes

This document covers installation, production configuration and runtime requirements. The shared installation
commands initialize the complete application schema and required seeders; feature sections cover their additional
configuration and external dependencies.

## Character profile images

Keep the configured private `local` disk durable across releases. Do not publish or symlink `character-images`
into the web root.
`GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ENABLED` defaults to true; avatar size, background maxima, byte limits, formats and mutation rate
are adjustable in `.env`. No source grants, TFS writes or queue worker are required for image changes.
Scheduler runs `game:characters:cleanup-images` hourly, removing bounded batches of retired/staged files after at
least an hour while preserving current references. Monitor command failures for storage/metadata problems.
Back up image metadata and private files together. See [Character images](character-images.md) for the full setup.

## Delayed character deletion

Review `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_DELAY_TIME` (168-hour / 7-day default) and `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_DELETION_ENABLED` (true by default).
They feed `config/game-character-deletion.php`. Scheduler runs
`game:characters:process-deletions` every minute; it performs real due deletions and dispatches durable mail jobs.
Keep a supervised default queue worker running. Verify source InnoDB/FKs/triggers and runtime SELECT/UPDATE/DELETE
grants; creation-only grants are insufficient. Do not run the processor casually on production data.
See [Delayed Character Deletion](character-deletion.md) for online-session limitations, support-only cancellation,
source rollback procedure, retention and SMTP edge cases.

## Character creation and visibility

Publish the `tfs-character-creation` config, configure offline database samples or the private JSON file, and verify
spawns and starter equipment before enabling `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_CREATION_ENABLED=true`.
Review staff-account initial visibility before sync.
Review the `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_MAX_CHARACTERS_PER_ACCOUNT`, `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MIN_LETTERS`,
`GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_MAX_LENGTH` and comma-separated `GAME_ACCOUNTS_CHARACTERS_CHARACTER_CREATION_DELETION_NAME_RESERVED_FRAGMENTS`
environment settings. Refresh config cache and restart long-running workers after configuration changes.
See [Character creation](character-creation.md) for runtime grants, safe recovery, JSON format and read-only repair.

## Account-ban deployment

Ban sync reads `account_ban_history` with `SELECT` privileges;
set `GAME_ACCOUNTS_CHARACTERS_ADVANCED_BAN_HISTORY_MAXIMUM_ROWS` for the deployment's complete historical row count
(default 10,000).
History import is append-only, deduplicates LAAC/TFS overlap, and never sends retrospective emails. Missing historical
read permissions or exceeded limits fail publication safely; monitor the sync before enabling it in production.

Independent ban synchronization runs every five minutes by default; public ban badges and the runtime write flag
are also enabled. Runtime writes remain unavailable until `GAME_ACCOUNT_BANS_MODERATOR_CHARACTER_ID` is set to
an existing TFS `players.id` in group 4, 5, or 6, not a TFS account ID or LAAC admin ID. Validate the tables for
TFS 1.5 downgrade by Nekiro (8.60), protect that persistent technical character from deletion, and verify
runtime grants, shared cache, and Scheduler. Start with `game:sync:account-bans --dry-run`. See
[Game Account Bans](bans.md) for all keys, setup commands, recovery rules, the TFS no-kick limitation, and
rollback precautions. No TFS DDL is applied by LAAC.

Ban mail uses a durable application outbox. Scheduler dispatches pending notices every
minute via `game:bans:dispatch-notifications`; keep a supervised default-queue worker running with `--timeout=30`,
shared-cache unique locks, bounded SMTP timeouts, and queue `retry_after` above 30 seconds. First synchronization of
existing linked active bans notifies their owners once. Impositions, shortenings, and early lifts notify; expiry does not.
Mail outages leave retryable intents and do not roll back bans. See [ban email delivery](bans.md#email-notifications).

## Installation and runtime

Production is assumed to run on Ubuntu with Nginx, PHP-FPM, Redis, and MariaDB. Production Docker is not assumed at this stage.

The CA and certificate under `.docker/local-tls/` belong exclusively to local development. They must not be copied to
a server or used as production TLS configuration. Production certificates should be provisioned by the deployment
platform or a public ACME provider, and production `APP_URL` and `SESSION_SECURE_COOKIE` must describe that HTTPS
origin.

Scenarios that require a real CDN, firewall, public TLS terminator, production asset build, persistent log storage, or
staging recovery process are tracked in [Pre-Production Security Validation](pre-production-security-validation.md).
Local `laac.test` results do not close those deployment gates.

Typical deployment commands:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan settings:sync-defaults
php artisan db:seed --class=AdminPermissionSeeder --force
php artisan db:seed --class=SeoPageSeeder --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Release versions

The admin dashboard shows the installed LAAC version. Public footers also show it by default. Change
**Show version in public footer** under **System Settings → Portal & Content → Appearance** to control
visibility on public pages.

A commit tagged `v1.0.0` shows that release version. Before the first tag, development builds use
`v1.0.0-dev` as their base. Later development builds use the next patch after the nearest release tag
on the first-parent history.

On `main` and `develop`, full checkouts add the first-parent commit count to the development
version. The count starts after the nearest release tag or at the first commit before the first
release. Other branches, detached builds and shallow checkouts use the abbreviated commit ID
without a build number. For example, `v1.0.0-dev.42+g0123456789` is a numbered
development build. Create and push a SemVer tag when releasing.

Composer generates the version metadata during autoload generation. Build from a full clone with
release tags and carry `bootstrap/cache/laac-version` into the deployed package when shipping without
Git. Run `composer laac:version` after updating a checkout if the deployment skipped Composer
scripts. Local requests can read the checkout directly so a new commit shows up without a build.

### Laravel configuration

Provision `SETTINGS_ENCRYPTION_KEY` before rebuilding Laravel configuration. For a new environment,
generate it with `php artisan settings:key:generate` and store it in `.env`. Restore the original key
alongside the database if it contains encrypted settings. See [Application settings](settings.md).

See [Downloads storage and operations](downloads.md#storage-and-operations) to provision package storage and optional
Nginx transfer offload.

For an always-on installation using cron, configure the process supervisor to run the following worker command.

```bash
php artisan queue:work --timeout=30
```

The scheduler needs a single cron entry:

```cron
* * * * * cd /path/to/laacApp && php artisan schedule:run >> /dev/null 2>&1
```

### Switchable background services

On a native systemd installation, `bin/background --native` controls the Scheduler and the default queue worker
together. Copy `deploy/systemd/laac-background@.service.example` to `/etc/systemd/system/laac-background@.service`
and adjust `WorkingDirectory`, `ExecStart`, `User`, and `Group` for the installation. Use the same PHP CLI and
application environment as the web deployment, with `pcntl` enabled. Run `sudo systemctl daemon-reload` after
installing or editing the unit. If this installation already uses a cron entry or a supervised queue worker,
retire those launchers and wait for their running work to finish before starting the systemd services.

```bash
bin/background --native status
sudo bin/background --native start
sudo bin/background --native stop
```

The units start on demand and require an explicit start after a server reboot. Stopping waits for active scheduler
passes first and then for the queue worker's current job. Pending jobs remain in this installation's queue. View
logs with `journalctl -u laac-background@scheduler -u laac-background@queue`.

When handing off a live TFS, wait for the old installation's stop command to finish before starting the new one.
HTTP and manual Artisan actions retain their configured database permissions. TFS can still execute commands it has
already received, and unfinished bridge intents stay in the originating LAAC database. Review pending and unknown
operations before switching.

### Scheduled content and sitemap

Due scheduled content is normalized to the explicit `published` state every ten minutes by default. Configure it with
`PORTAL_CONTENT_PUBLISHING_SEO_SCHEDULED_PUBLICATION_ENABLED`, `PORTAL_CONTENT_ADVANCED_PUBLICATION_SCHEDULE`, and
`PORTAL_CONTENT_ADVANCED_PUBLICATION_BATCH_SIZE`. Public reads remain time-aware, so a delayed scheduler does not
delay visibility. The non-overlapping task writes transition, failure, and
batch-summary events to `storage/logs/content-operations.log`.

The sitemap task is enabled by default and runs nightly according to `PORTAL_CONTENT_ADVANCED_SITEMAP_SCHEDULE` (`0 2 * * *` by
default). The scheduler user must be able to create temporary files in `public/` and atomically replace
`public/sitemap.xml`. Run an initial generation during deployment after migrations and required seeders:

```bash
php artisan seo:sitemap:generate
```

Set `PORTAL_CONTENT_PUBLISHING_SEO_SITEMAP_ENABLED=false` only when another deployment process owns sitemap publication. This removes the
scheduled task and the sitemap declaration from dynamic `robots.txt`, while preserving manual command access.

Media Library assets use explicitly recorded Laravel Filesystem disks. Deployments must make those disks durable across
releases and ensure each adapter can generate a public URL. The default local driver stores files below
`storage/app/public`, exposed through `public/storage`; object-storage deployments may point `CONTENT_MEDIA_DISK` at an
S3-compatible or custom public disk. Saved content contains an asset UUID instead of its storage path, so a relocation
process can copy originals/variants and update their disk/path metadata without rewriting content. Keep the old storage
available until that process has been verified, and do not enable physical cleanup during a migration.

Game database credentials stay in environment/deployment secrets. Same-host installations can use direct loopback or
a Unix socket. Remote installations can use a private network/VPN or LAAC's persistent SSH tunnel with a private key,
optional passphrase file, and strict host-key verification. See [Game Database Transport](game-database-transport.md)
before enabling remote access. Keep SSH material outside the deployed application tree, use a dedicated server-side
restricted key, and restart the tunnel plus all long-running PHP processes after rotating its secrets.

Game-engine mapping is enabled separately with `GAME_DRIVER`. Leave it at `null` for a portal-only installation. A
configured driver uses the read-only `GAME_DB_USERNAME` for schema inspection and reads. Account writes are another
explicit switch and use separate `GAME_DB_RUNTIME_USERNAME` / `GAME_DB_RUNTIME_PASSWORD` credentials. Validate the
driver and transport after deployment with:

```bash
php artisan game:driver:status
php artisan game:driver:schema-check
php artisan game:sync:status
```

Account integration defaults to enabled. Before opening registration, review the profile and least-privilege
runtime grants, then run:

```bash
php artisan game:accounts:status
php artisan game:accounts:reconcile --dry-run
```

Account reconciliation has its own enable flag, schedule, and batch size. It checks only existing links and never
imports unrelated engine rows. See [Game account integration](game-account-integration.md) for the transaction model,
password re-entry rationale, supported TFS profiles, and failure behavior.

An installation connected to an existing server imports its pre-existing accounts explicitly:

```bash
php artisan game:accounts:import --dry-run
php artisan game:accounts:import
```

The sweep requires the active driver to declare `accounts.read.bulk`, reads through the read-only game connection, and
records what the engine holds in a neutral pending table. It creates no LAAC identity and sends nothing. A dry run
performs the same classification inside a transaction it rolls back, so its counters are exact. Repeated runs are
idempotent: completed and revoked records are never reopened, and a record parked as a conflict is re-evaluated once the
underlying engine data is corrected. The run is bounded and exclusive, so a second concurrent sweep fails fast.

Reconstruction settings are separate from reconciliation:

```dotenv
GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED=false
GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_DELIVERY_SCHEDULE="*/15 * * * *"
GAME_ACCOUNT_RECONSTRUCTION_LOCK_TIME=15m
GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECONSTRUCTION_IMPORT_BATCH_SIZE=500
GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_DELIVERY_BATCH_SIZE=50
GAME_ACCOUNTS_CHARACTERS_ADVANCED_RECOVERY_LINK_MAX_SEND_ATTEMPTS=3
GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_TTL_TIME=3d
GAME_ACCOUNT_RECONSTRUCTION_COMPLETION_PREPARED_TIMEOUT_TIME=5m
```

Once the parked records have been reviewed, delivery runs on its own schedule, or manually:

```bash
php artisan game:accounts:send-reconstruction-links --dry-run
php artisan game:accounts:send-reconstruction-links
```

`GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_RECOVERY_LINK_DELIVERY_ENABLED` governs scheduled link delivery, not the import command, so an operator imports,
reviews the parked records, and only then enables delivery. The command sweeps lapsed links back into the queue, issues a
fresh single-use link per selected record, and mails it; it exits non-zero when any delivery failed. The link TTL bounds how long a reconstruction link stays
usable; lower it when the imported addresses are old enough that some may have been recycled.
The completion timeout controls when a journaled `prepared` or `game_committed` claim is considered abandoned and may
be recovered. Keep it above the longest expected password write; a fresh claim blocks duplicate driver calls.

Set `GAME_ACCOUNTS_CHARACTERS_ACCOUNTS_BLOCK_UNVERIFIED_LOGIN=true` only after `game:driver:status` shows the
`accounts.login.block_pending_email_verification` capability. The flag affects new registrations. Before disabling
account integration or replacing the driver/profile, use `game:accounts:status` to find links awaiting email
verification; those links cannot be activated while their original runtime driver is unavailable.

Bulk character, delta character, online, and death schedules have independent enable flags and cron expressions.
Enable only capabilities declared by the selected driver, run Laravel Scheduler continuously, and configure external
rotation for `storage/logs/game-sync-operations.log`. After changing driver/profile/server/schedule configuration,
rebuild the configuration cache and restart PHP-FPM, scheduler, and long-running workers. See
[Game driver architecture](game-driver-architecture.md).

All four shipped TFS profiles support bulk character, online and death snapshots. Install the vocation catalog
from the datapack used by your server. Use the same profile ID as LAAC's `GAME_DRIVER_PROFILE`.

```bash
profile=tfs-0.4  # Replace with your configured profile ID.
catalog_dir="storage/app/private/game-drivers/tfs/$profile"
install -d -m 750 "$catalog_dir"
install -m 640 /path/to/tfs/data/XML/vocations.xml "$catalog_dir/vocations.xml"
```

Keep this server-owned XML outside `public/` and readable by the PHP and scheduler users. The file is deployment data
and remains ignored by Git. Schema inspection and character synchronization fail closed if it is missing, malformed,
contains duplicate IDs, omits a valid `fromvoc`, contains a dangling or cyclic `fromvoc` chain, or does not define a
vocation referenced by a player.

```bash
bin/artisan game:driver:schema-check
bin/artisan game:sync:characters --mode=bulk --dry-run
bin/artisan game:sync:characters --mode=bulk
bin/artisan game:sync:status
```

The dry run reads and validates the same complete source sweep and reports predicted created, updated, and newly
missing counters. It acquires the normal synchronization lock but creates no run, staging rows, checkpoint, or
published character changes.

The first successful sweep may include characters whose accounts are still awaiting reconstruction or are excluded
from ownership. This is expected: `game_characters` is an internal source read model, not evidence that a LAAC user owns
or may publicly expose the character.

The public character catalog maps its internal default world to the current logical server and uses deliberately
generous search limits. Single-world public URLs deliberately contain no redundant world key:

```dotenv
GAME_WORLD_PUBLIC_CHARACTER_INFO_WORLD_NAME=Primary
GAME_WORLD_PUBLIC=true
GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MIN_LENGTH=2
GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_MAX_LENGTH=64
GAME_WORLD_PUBLIC_CHARACTER_INFO_SEARCH_RESULTS_PER_PAGE=20
GAME_WORLD_ADVANCED_GUEST_SEARCHES_PER_WINDOW=60
GAME_WORLD_ADVANCED_PLAYER_SEARCHES_PER_WINDOW=120
GAME_WORLD_ADVANCED_SEARCH_RATE_LIMIT_WINDOW_TIME=1m
GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_RATE_LIMIT_ENABLED=true
GAME_WORLD_ADVANCED_PROFILE_REQUESTS_PER_MINUTE=60
GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_OUTFITS=false
GAME_WORLD_PUBLIC_CHARACTER_INFO_SHOW_EQUIPMENT=false
GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_PER_PAGE=50
GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_HIGHSCORES_MAX_RESULTS=200
TFS_PUBLIC_VOCATION_ALIASES=
```

`GAME_WORLD_PUBLIC` must remain `true` in this single-world release; it is not a catalog feature flag. Disabling the
only configured default world is rejected during application bootstrap.

Profile reads have a separate default limit of 60 requests per minute per IP, shared across names and languages,
including 404 responses and authenticated visitors. Exceeding it returns 429 with `Retry-After`. The profile limiter
can be disabled with `GAME_WORLD_PUBLIC_CHARACTER_INFO_PROFILE_RATE_LIMIT_ENABLED=false`; search limits remain active. Configure
trusted proxies correctly so visitors are neither grouped under the proxy IP nor allowed to spoof their source IP.
After changing environment settings, clear or rebuild the Laravel configuration cache.

Highscores cap each filtered category at 200 characters by default, independently from bulk import size. Configure
category selection/order under `config/game-highscores.php`. Run a complete bulk synchronization to populate skill
categories; online sync alone does not import skills. The schema check
requires the configured skill and progress columns. See [Highscores](highscores.md) for configuration and custom profiles.

The profile for TFS 1.5 downgrade by Nekiro (8.60) treats `players.group_id` values 1, 2, and 3 as public and
every other value as privileged staff. Confirm that mapping against the server's `groups.xml` before enabling
character synchronization. A different mapping requires a dedicated driver profile rather than an environment
override.

The operator must copy the active game server's `data/XML/vocations.xml` to
`storage/app/private/game-drivers/tfs/nekiro-1.5-8.6/vocations.xml`. A local `vocations_original.xml`, if retained, is
only an operator reference and is never read at runtime. Synchronization stores the source key plus the XML-derived
public name and transitive `fromvoc` group snapshots in the read model. Vocation `0` is valid and represents a
character that has not selected a vocation yet, commonly on Rookgaard.

Open-source defaults contain no server-specific aliases. An operator whose engine exposes technical vocations may set
comma-separated source-to-public mappings such as `TFS_PUBLIC_VOCATION_ALIASES=20:12,21:12,23:12`. Both IDs must exist
in the active XML. After replacing the XML or changing aliases, run a complete bulk synchronization before expecting
public search, profiles, vocation filters, or highscores to change.

`GAME_SERVER_KEY` remains both the current runtime server identifier and the internal default world key. Public detail
URLs use `/characters/{characterName}`. Public routing, driver resolution, database connections, scheduler, and
account writes support one active runtime source. Multi-world is outside the current scope; do not configure a second
world definition.

## Online Snapshot Operations

Validate source access and populate the character and online projections before exposing the page:

```bash
bin/artisan game:driver:schema-check
bin/artisan game:sync:characters --mode=bulk
bin/artisan game:sync:online --dry-run
bin/artisan game:sync:online
bin/artisan game:sync:status
```

The existing `game` SELECT credentials cover `players_online` and the approved `players` columns. No runtime write
connection is used. The private vocation XML is required because both readers share the character mapper.

```dotenv
GAME_WORLD_ADVANCED_ONLINE_SYNC_ENABLED=false
GAME_WORLD_ADVANCED_ONLINE_SYNC_SCHEDULE="* * * * *"
GAME_WORLD_ADVANCED_MAXIMUM_ONLINE_CHARACTERS=5000
GAME_WORLD_ADVANCED_ONLINE_SNAPSHOT_MAX_AGE_TIME=3m
GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_PER_PAGE=50
GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_CHART_ENABLED=false
```

After successful manual verification, set `GAME_WORLD_ADVANCED_ONLINE_SYNC_ENABLED=true`, rebuild cached configuration, and restart
scheduler/workers. Keep the scheduler running each minute. Source capture is one bounded read held in PHP memory;
choose a realistic ceiling for the installation. Overflow fails the run rather than publishing a truncated list.
Public page-size options live in `game-online.page_size_options` (25/50/100 by default); the default must be one of
those options. Staleness accepts 1–86400 seconds; the source ceiling accepts 1–100000.

Online-count sample collection starts with the first successful sync, regardless of the chart flag.
Set `GAME_WORLD_ONLINE_PLAYERS_HIGHSCORES_DEATHS_ONLINE_CHART_ENABLED=true` and refresh
cached configuration to show the 24-hour chart. Historic counts are not reconstructed from the run journal.

The public page at `/characters/online` shows the last list with a warning after the freshness threshold. A successful
empty result displays zero public players; a source failure does not replace the last list with zero. Before the first
compatible successful run, online data is unavailable. Counts exclude hidden/staff/missing and not-yet-imported
characters. Run bulk character sync independently to refresh names, professions, levels, and character availability.
The online snapshot is not a game-server health check: an empty MEMORY table after engine/database restart can be
observed as a successful empty list. Keep MariaDB app reads at REPEATABLE READ for consistent checkpoint/page reads.

### Game server status

Set `GAME_SERVER_STATUS_HOST` to the game engine hostname or IP and `GAME_SERVER_STATUS_PORT` to its TCP status
port (7171 by default for TFS 1.5 downgrade by Nekiro (8.60)). The host is resolved from the PHP/scheduler
environment; inside Docker, `127.0.0.1` refers to the container. An empty host disables the probe. After
refreshing configuration, run `bin/artisan game:server:check-status` for the first observation. The scheduler
refreshes it every minute. Use a shared cache so the web and scheduler processes see the same value.

The header count still comes from the LAAC online projection. Green means TFS returned a valid TSQP response;
red means the probe received no valid response (which can also be a network or firewall issue). The link is neutral
without a current observation; cached results expire after three minutes. This checks the engine, not login readiness
or database health. Only the scheduler or the explicit command connects to the status port.

## Death History

For TFS 1.5 downgrade by Nekiro (8.60), grant the source reader SELECT access to `player_deaths`. Validate with
`game:driver:schema-check`, `game:sync:deaths --dry-run`, and a real `game:sync:deaths` before relying on the
public list. The death schedule defaults to enabled every five minutes for a supporting profile; it does not
require online scheduling. Set `GAME_WORLD_ADVANCED_DEATHS_SYNC_ENABLED=false` if the deployment is not ready
for scheduled reads. Measure source and publication cost on the actual installation. See
[Character Death History](deaths.md).

## Request Origin Trust

LAAC supports direct Nginx deployments and deployments where a CDN or load balancer is the immediate public edge.
Forwarded request metadata is ignored unless the immediate proxy is explicitly trusted.

### Direct Nginx

For:

```text
Internet -> Nginx -> PHP-FPM
```

leave the proxy list empty:

```dotenv
TRUSTED_PROXIES=
TRUSTED_PROXY_HEADERS=x-forwarded
```

Nginx passes its client address to PHP-FPM as `REMOTE_ADDR`. A client-supplied `X-Forwarded-For` is not trusted, so it
cannot bypass per-IP limits or poison login/audit addresses.

### Cloudflare or another CDN/load balancer

For:

```text
Internet -> Cloudflare/CDN/LB -> Nginx -> PHP-FPM
```

set `TRUSTED_PROXIES` to a comma-separated list containing only the immediate provider's current IPv4/IPv6 addresses or
CIDR ranges:

```dotenv
TRUSTED_PROXIES=192.0.2.0/24,2001:db8:1234::/48
TRUSTED_PROXY_HEADERS=x-forwarded
```

The example ranges are documentation-only and must not be copied into production. Obtain the real ranges from the
provider, keep them current, and prevent direct access to the origin whenever possible. LAAC rejects wildcard,
hostname, malformed, and `REMOTE_ADDR` proxy entries so an accidentally broad setting cannot silently trust arbitrary
clients.

Supported header conventions are:

- `x-forwarded` for Cloudflare and conventional reverse proxies;
- `forwarded` for RFC 7239 `Forwarded`;
- `aws-elb` for the Symfony/Laravel AWS ELB header set.

If Nginx's `real_ip` module already validates the CDN ranges and replaces `$remote_addr` with the original client,
leave `TRUSTED_PROXIES` empty in Laravel. Do not restore the client address independently at both layers without testing
the complete chain.

`APP_URL` is always an allowed HTTP host. Additional exact host aliases can be configured without schemes or ports:

```dotenv
TRUSTED_HOSTS=www.example.com
TRUSTED_HOSTS_INCLUDE_SUBDOMAINS=false
```

Subdomains are opt-in. Invalid hosts and proxy ranges fail during application bootstrap instead of weakening request
validation. Rebuild the configuration cache and restart PHP-FPM/queue workers after changing any of these values.

### Proxy verification

Before exposing an installation:

1. confirm that a direct request records the real client IP;
2. confirm that a request through every supported CDN/LB records the same IP;
3. send a forged `X-Forwarded-For` directly to the origin and confirm it is ignored;
4. verify HTTPS URL generation and secure cookies through the proxy;
5. verify login, registration, support, agreement, and audit records from two independent client addresses.

## Baseline Response Security Headers

The supplied HTTPS Nginx server emits:

```nginx
add_header Strict-Transport-Security "max-age=31536000" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
```

Copy these directives into the production HTTPS `server` block. Do not emit HSTS from a plaintext HTTP virtual host.
Do not add `preload` or `includeSubDomains` until every affected hostname is permanently HTTPS-capable. When a CDN
owns response headers, configure the policy in one layer and verify the final response rather than publishing
conflicting values.

Content Security Policy is generated by application middleware because its script/style nonce changes for every HTML
response. Do not duplicate CSP in Nginx or at a CDN. Deploy with `CSP_MODE=report-only`, configure only necessary
third-party origins, complete the browser inventory, and move to enforcement according to
[Content Security Policy](csp.md). The baseline Nginx headers do not claim CSP protection by themselves.

When browser reporting is enabled, reject oversized reports before PHP in the production HTTPS server:

```nginx
location = /__laac/csp-report {
    client_max_body_size 16k;

    # Pass this request to LAAC's public/index.php front controller.
}
```

The supplied local Nginx configuration contains the complete FastCGI form of this location. Keep the edge value aligned
with `CSP_REPORT_MAX_REQUEST_SIZE`; the default for both is 16 KiB. Do not lower the server-wide upload limit to the CSP
limit. Configure an equivalent exact-path body limit at another load balancer/CDN where supported. Application
rate-limiting remains necessary, while distributed flood protection belongs at the public edge.

## APP_KEY Backup, Restore, and Rotation

`APP_KEY` is not replaceable application configuration. It is a deployment secret required to decrypt or validate:

- Laravel-encrypted cookies and framework payloads;
- active encrypted guest support-thread tokens;
- encrypted recovery-key security-report tokens;
- encrypted Filament action and authentication state;
- encrypted admin TOTP secrets.

`SESSION_ENCRYPT=false` means the Redis session payload itself is not encrypted, but it does not remove the application's
dependency on `APP_KEY`. A database or Redis backup without the matching key is not a complete recoverable backup.

For every production installation:

1. generate a unique key on the deployment, never in source control or an example environment file;
2. store an exact backup in a deployment secret manager or offline encrypted recovery store, separately from the
   database backup;
3. restrict access and audit reads or replacements through the secret-management platform;
4. perform a restore drill in an isolated environment using copies of the database, Redis data when relevant, and
   storage disks;
5. verify decryption of representative long-lived records rather than treating a successful application boot as proof
   of recovery.

For a planned rotation:

1. take recoverable backups of the current environment, application database, and durable storage;
2. preserve the old `APP_KEY` exactly;
3. generate a new key and make it the active `APP_KEY`;
4. add the old key to the comma-separated `APP_PREVIOUS_KEYS` list;
5. rebuild the configuration cache and restart PHP-FPM, queue workers, and scheduler processes as one controlled
   deployment;
6. verify authentication, locale cookies, guest support links, recovery report links, and encrypted records;
7. keep every previous key until all data and cookies encrypted with it have been re-encrypted or have expired.

Laravel can decrypt with `APP_PREVIOUS_KEYS`, but reading a value does not automatically rewrite every stored
ciphertext. LAAC does not currently provide a bulk re-encryption command, so do not remove a previous key merely because
the deployment smoke test passed.

If the active key is lost, restore the exact backed-up value before attempting a rotation. Generating a replacement
first invalidates cookies and makes database ciphertext unreadable. Without any recoverable old key, affected guest
links and report tokens cannot be restored. Enrolled administrators require a controlled reset with
`php artisan admin:two-factor:disable <email> --force`; the replacement key cannot decrypt their old TOTP secrets.

## Recovery-Key Lookup Secrets

Recovery-key lookup uses a dedicated HMAC key rather than `APP_KEY`. For installations with a writable `.env`, let
LAAC generate 32 random bytes and configure both required values without printing the secret:

```bash
php artisan accounts:recovery-key-secret:generate --key-id=production-v1
```

The command is safe for initial setup: it refuses to replace an existing or malformed non-empty configuration unless
`--force` is explicit. Do not use `--force` as a shortcut for routine rotation because replacing the key ring can
invalidate existing recovery-key lookups.

Deployments that inject secrets externally can generate and display complete assignments without changing `.env`:

```bash
php artisan accounts:recovery-key-secret:generate --key-id=production-v1 --show-generated
```

`--show-generated` always creates and prints a new random secret; it does not display or copy the configuration already
present in `.env`. The explicitly supplied `--key-id` identifies that newly generated key. Store the resulting values
in the deployment secret manager. They have this shape:

```dotenv
ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=production-v1
ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS="production-v1:base64:<generated value>"
```

The example intentionally contains no usable secret. Key IDs contain only letters, digits, underscores, and dashes
and are not secret. Each `base64:` value must decode to 32-64 bytes. LAAC accepts at most three comma-separated keys
during a controlled rotation. A missing, malformed, weak, duplicated, or unselected key is rejected when a
recovery-key operation tries to use it; unrelated installation and recovery commands remain available so an operator
can repair configuration.

Back up every configured lookup key outside the application database and source tree. A database backup without the
matching HMAC keys cannot perform indexed recovery-key lookup, and bcrypt hashes cannot reconstruct those lookup
digests. Losing the active and previous keys therefore requires affected recovery keys to be cleared and regenerated
through an authenticated account workflow.

To rotate without changing users' raw recovery keys:

1. generate a new independent key and retain the old value;
2. add both entries to `ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS`;
3. change `ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID` to the new ID;
4. rebuild the configuration cache and restart PHP-FPM, workers, and scheduler processes together;
5. verify new key generation, pending activation, and emergency email change;
6. retain the old key while any active or pending database row carries its key ID.

For example:

```dotenv
ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=production-v2
ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS="production-v2:base64:<new>,production-v1:base64:<old>"
```

Successful recovery-key use rewrites the user's lookup digest under the current key while leaving the bcrypt hash and
raw recovery key unchanged. More explicitly, LAAC derives indexed lookup candidates with the current and retained
previous peppers. If a submitted recovery key locates a record under a previous key ID, bcrypt remains the authoritative
final verification. Only after that check succeeds does LAAC rewrite the record's lookup digest and lookup-key ID under
the current pepper. Newly generated and pending keys always use the current key. The user-facing key remains the same
`RK1-...` value throughout this lazy migration.

There is no bulk rewrite because LAAC never stores raw recovery keys. Before removing an old key, count all active and
pending references:

```sql
SELECT recovery_key_lookup_key_id AS key_id, COUNT(*) AS records
FROM users
WHERE recovery_key_hash IS NOT NULL
GROUP BY recovery_key_lookup_key_id;

SELECT new_recovery_key_lookup_key_id AS key_id, COUNT(*) AS records
FROM user_recovery_key_change_requests
WHERE status = 'pending'
GROUP BY new_recovery_key_lookup_key_id;
```

Do not remove a previous key while either query reports its ID. Deployments that need a fixed rotation deadline must
explicitly revoke or regenerate the remaining recovery keys instead of enabling a table-scanning fallback.

## Public-User Two-Factor Authentication

Public portal TOTP is configured independently from admin MFA:

```dotenv
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED=true
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED=false
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ISSUER="${APP_NAME}"
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RECOVERY_CODE_COUNT=10
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_TOTP_STEP_TOLERANCE=1
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_TTL_TIME=5m
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_CHALLENGE_ATTEMPTS=5
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_LIMIT=5
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_REQUEST_WINDOW_TIME=1h
PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_RESET_DELAY_TIME=15m
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_SCHEDULE="* * * * *"
PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_BATCH_SIZE=100
```

`PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_ENABLED` is the global portal switch. Turning it off bypasses challenges but deliberately preserves
stored enrollments so they return when it is enabled again. `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_REQUIRED` has effect only while the
feature is enabled; optional mode leaves enrollment available under Account Security, while required mode gates
protected account and support pages until enrollment is complete.

Use a stable issuer containing no secret data, keep production clocks synchronized through NTP, and back up `APP_KEY`:
public TOTP secrets use its encrypted cast. Recovery codes are shown only at issuance and stored as bcrypt hashes.
These settings apply only to LAAC portal identities and never read or write a game-engine `accounts.secret`.

The Recovery Key (`RK1-...`) reset flow remains pending for `PLAYER_ACCOUNTS_PASSWORDS_RECOVERY_2FA_TWO_FACTOR_RESET_DELAY_TIME` and sends a
cancellation link to the account mailbox. It depends on both correctly configured mail delivery and the normal
recovery-key lookup HMAC key ring. Run Laravel Scheduler continuously; it invokes
`accounts:activate-pending-two-factor-resets` according to `PLAYER_ACCOUNTS_ADVANCED_TWO_FACTOR_RESET_SCHEDULE`. The command processes a
bounded batch and returns failure when any row fails so monitoring can alert an operator. Reset activation clears the
factor and revokes every public session.

After changing these values in a cached deployment, rebuild configuration cache and restart PHP-FPM, scheduler, and
long-running workers together. System Status reports invalid configuration without exposing issuer or secret material.

## Pre-production Privacy and Cookie TODO

LAAC does not currently need a consent-management popup solely because it uses cookies. The current application
inventory is limited to:

- the Laravel session cookie required for authentication, request state, and security;
- the encrypted `laac_locale` preference cookie, stored after the visitor selects a public language;
- Cloudflare Turnstile on configured protected forms. The standard integration processes browser and request signals,
  but LAAC does not enable Turnstile pre-clearance, which is the optional mode that issues the `cf_clearance` cookie.

These uses are intended to provide functionality or security requested by the visitor rather than analytics,
advertising, or cross-site profiling. Before the first public production deployment:

1. Perform a final browser-storage and third-party-script audit against the actual production build.
2. Publish accessible Privacy Policy and Cookie Policy CMS pages and link them from the public footer.
3. Document each cookie or equivalent storage mechanism, including its provider, purpose, lifetime, scope, and whether
   it is essential.
4. Describe Turnstile processing, Cloudflare's role, the applicable lawful basis, relevant international data-transfer
   information, and links to Cloudflare's current privacy documentation.
5. Confirm that the locale cookie is created only as a consequence of an explicit language choice and remains limited
   to that preference.
6. Obtain deployment-specific legal review where required; this documentation records the technical inventory and is
   not legal advice.

Do not add a cosmetic `Accept all` popup while only essential or explicitly requested functionality is present. If a
future milestone introduces optional analytics, advertising, tracking, or another provider that uses non-essential
storage, re-audit the site and implement prior consent. Such scripts and storage must remain blocked until consent is
given, refusal must be as accessible as acceptance, and consent withdrawal must be available. The decision must be
revisited when implementing the optional reCAPTCHA adapter because its provider-specific cookies and processing may
differ from Turnstile.

## Guild deployment

Run `game:sync:guilds --dry-run` and `game:sync:guild-wars --dry-run` before their first normal runs. Both
schedules default to every five minutes and remain independent from the public visibility flags. The active
profile must implement the declared capabilities. The profile for TFS 1.5 downgrade by Nekiro (8.60) supplies
separate guild and war readers plus offline-founder creation. No TFS schema migration is performed.

Read credentials need SELECT on guild/rank/member/invitation/war/kill tables. Creation uses the existing configured
runtime game connection and transactional guild/rank/membership tables with INSERT grants. Keep private local storage
writable for sanitized guild avatars. Hourly orphan cleanup and five-minute recruitment expiry run through Scheduler.
Configuration keys and activation/recovery limitations are documented in [Guilds](guilds.md).
`GUILDS_WARS_GUILDS_SUMMARY_MAX_LENGTH=38` and `GUILDS_WARS_GUILDS_DESCRIPTION_MAX_LENGTH=5000`
configure the shared creation/leader/admin text limits; rebuild config caches after changing them.

Guild admission/member changes use the optional [Lua/SQL bridge](../integrations/tfs/README.md),
installed manually in TFS.
Set `GAME_BRIDGE_ENABLED=true` only after installing its source tables, procedures and GlobalEvent according to
the bridge installation instructions. Verify the ping, admission and member-change capabilities in System Status.
`GAME_BRIDGE_COMMAND_TTL_TIME=2m` and `GAME_BRIDGE_STALE_AFTER_TIME=15s` bound command/heartbeat validity.
Keep Scheduler running for ten-second reconciliation; no queue worker is required. System Status has an explicit
bridge probe, and System / Game Bridge Operations shows its read-only journal. Online guild changes also require
the engine runtime-refresh extension. War writes use their own runtime handlers and death hook.
Local [war agreements](guild-wars.md) use preset settings from `GUILDS_WARS_WARS_*`. Keep
**Guild war access** set to **Read only** until the war-specific Lua handlers are available. The minute
`game:guilds:process-wars` scheduler handles local expiry and capability-gated publication; it needs no queue worker.
Seed current admin permissions for the separate war-management permission.
Leadership transfer, succession and dissolution require the matching bridge SQL/Lua handlers; installation
commands and source grants are in the [bridge guide](../integrations/tfs/README.md).
The scheduler also collects optional metric history (`INTEGRATIONS_GAME_BRIDGE_METRICS_ENABLED=true`,
`INTEGRATIONS_ADVANCED_BRIDGE_METRICS_SCHEDULE="* * * * *"`), with seven-day default retention controlled by
`INTEGRATIONS_GAME_BRIDGE_METRICS_RETENTION_TIME`. Daily pruning is local-only. No extra Lua handler or write grant is
needed for collection. See [monitoring configuration](game-bridge-monitoring.md#history-and-charts).
`GUILDS_WARS_LIFECYCLE_NOTICES_AUTOMATION_ENABLED=true` enables the minute lifecycle scan.
`GUILDS_WARS_LIFECYCLE_NOTICES_DISSOLUTION_DELAY_TIME` sets the delay before dissolution. Its default is `3d`.
Seed current admin permissions and review source `allow_admin_guild_ops` explicitly.
See [lifecycle operations](guild-leadership-and-deletion.md) for maintenance/restore limitations.
Rebuild configuration/route caches and restart long-running scheduler/workers after
deployment as usual; no guild mail queue is required by this workflow.

Member changes require EXECUTE on the installed source procedure, UPDATE/DELETE on guild_membership and SELECT
on predicate tables including guild_wars. See [member operations](guild-member-management.md) for authority,
source/client checks and recovery limitations.

Scheduler runs recruitment maintenance every five minutes and bridge reconciliation every ten seconds.
See [recruitment recovery](guild-recruitment-lifecycle.md) before manually intervening in pending operations.

## Houses deployment

Use `game:sync:houses --dry-run` before the first catalog publication. The [Houses configuration](houses.md)
covers both modes and their schedules. For `read_write`, complete the [native house installation and market
handoff](../integrations/tfs/patches/house-auctions/README.md), apply application migrations, seed admin
permissions, and run **Check house auction runtime** in System Status. Verify the primary and player sale
capabilities against the running TFS binary.

Keep Scheduler running for financial reconciliation. The queue worker delivers outbid notices, sale emails and
guild sale approval alerts. Runtime leadership transfers with a guild house require LAAC's game database account
to read the native transfer journal. See the [source grants](../integrations/tfs/patches/house-auctions/README.md#2-install-financial-sql).

## Public Locale Configuration

Public localization uses:

```dotenv
PUBLIC_LOCALES=en,pl,br
PUBLIC_DEFAULT_LOCALE=en
PUBLIC_FALLBACK_LOCALE=en
PUBLIC_LOCALE_COOKIE=laac_locale
PUBLIC_LOCALE_COOKIE_TIME=365d
```

The default and fallback locale must both appear in `PUBLIC_LOCALES`; invalid configuration fails during application
bootstrap instead of silently changing URL semantics. Changing the default locale changes which language owns
unprefixed public URLs, so deployments should review redirects, CDN/search caches, canonical links, and externally
published URLs before making that change. Rebuild both configuration and route caches after locale configuration or
route changes.
