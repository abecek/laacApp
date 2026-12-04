<?php

declare(strict_types=1);

use App\Application\Auth\AdminAuthConfiguration;
use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\Content\ContentMediaConfiguration;
use App\Application\Content\ContentPublicationConfiguration;
use App\Application\Content\SitemapConfiguration;
use App\Application\GameAccount\GameAccountConfiguration;
use App\Application\GameAccount\GameAccountReconstructionConfiguration;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameCharacter\Deletion\CharacterDeletionConfiguration;
use App\Application\GameDriver\GameDeathsConfiguration;
use App\Application\GameDriver\GameDriverConfiguration;
use App\Application\GameDriver\GameServerStatus;
use App\Application\GameDriver\SynchronizeGameDeathSnapshot;
use App\Application\Support\SupportConfiguration;
use Illuminate\Console\Scheduling\Schedule;

/** @var Schedule $schedule */
$supportConfig = app(SupportConfiguration::class);
$authConfig = app(PublicAuthConfiguration::class);
$publicTwoFactorConfig = app(PublicTwoFactorConfiguration::class);
$adminAuthConfig = app(AdminAuthConfiguration::class);
$contentMediaConfig = app(ContentMediaConfiguration::class);
$contentPublicationConfig = app(ContentPublicationConfiguration::class);
$sitemapConfig = app(SitemapConfiguration::class);
$gameDriverConfig = app(GameDriverConfiguration::class);
if (config('game-bridge.enabled') && config('game-bridge-metrics.enabled')) {
    $schedule->command('game:bridge:collect-metrics')
        ->cron((string) config('game-bridge-metrics.schedule'))->withoutOverlapping(5);
}
$schedule->command('game:bridge:prune-metrics')->daily()->withoutOverlapping(10);
// Financial recovery must outlive page/mode switches; it never authorizes a new bid.
if (config('game-houses.mode') === 'read_write') {
    $schedule->command('game:houses:process-rent')->everyMinute()->withoutOverlapping(5);
}
$schedule->command('game:houses:deliver-rent-mail')->everyMinute()->withoutOverlapping(5);
$schedule->command('game:houses:process-auctions')->everyMinute()->withoutOverlapping(5);
$schedule->command('game:houses:dispatch-outbid-mail')->everyMinute()->withoutOverlapping(5);
if (config('game-houses.sync_enabled')) {
    $schedule->command('game:sync:houses')->cron(config('game-houses.sync_schedule'))->withoutOverlapping(10);
}
if (config('game-guilds.sync_enabled')) {
    $schedule->command('game:sync:guilds')->cron(config('game-guilds.sync_schedule'))->withoutOverlapping(10);
}
if (config('game-guilds.wars_sync_enabled')) {
    $schedule->command('game:sync:guild-wars')->cron(config('game-guilds.wars_sync_schedule'))->withoutOverlapping(10);
}
$gameAccountConfig = app(GameAccountConfiguration::class);
$reconstructionConfig = app(GameAccountReconstructionConfiguration::class);

$schedule->command('accounts:activate-pending-recovery-keys')
    ->cron($authConfig->recoveryKeyChangeSchedule())
    ->withoutOverlapping();

if ($publicTwoFactorConfig->enabled()) {
    $schedule->command('accounts:activate-pending-two-factor-resets')
        ->cron($publicTwoFactorConfig->resetSchedule())
        ->withoutOverlapping();
}

if ($authConfig->publicLoginHistoryCleanupEnabled()) {
    $schedule->command('accounts:prune-public-login-events')
        ->cron($authConfig->publicLoginHistoryCleanupSchedule())
        ->withoutOverlapping();
}

if ($adminAuthConfig->loginHistoryCleanupEnabled()) {
    $schedule->command('accounts:prune-admin-login-events')
        ->cron($adminAuthConfig->loginHistoryCleanupSchedule())
        ->withoutOverlapping();
}

if ($supportConfig->autoCloseResolvedTicketsEnabled()) {
    $schedule->command('support:tickets:auto-close-resolved')
        ->cron($supportConfig->autoCloseResolvedTicketsSchedule())
        ->withoutOverlapping();
}

if ($supportConfig->attachmentRetentionEnabled()) {
    $schedule->command('support:tickets:apply-attachment-retention')
        ->cron($supportConfig->attachmentRetentionSchedule())
        ->withoutOverlapping();
}

if ($contentMediaConfig->orphanCleanupEnabled()) {
    $schedule->command('content:media:cleanup')
        ->cron($contentMediaConfig->orphanCleanupSchedule())
        ->withoutOverlapping();
}

if ($contentPublicationConfig->enabled()) {
    $schedule->command('content:publish-due')
        ->cron($contentPublicationConfig->schedule())
        ->withoutOverlapping();
}

$schedule->command('downloads:purge-expired')->daily()->withoutOverlapping();
$schedule->command('shop:process-orders')->cron((string) config('item-shop.schedule'))->withoutOverlapping(10);
$schedule->command('shop:reconcile-stripe-payments')
    ->cron((string) config('item-shop.payments.stripe.reconciliation_schedule'))->withoutOverlapping(10);

if ($sitemapConfig->enabled()) {
    $schedule->command('seo:sitemap:generate')
        ->cron($sitemapConfig->schedule())
        ->withoutOverlapping();
}

if ($gameDriverConfig->characterBulkEnabled()) {
    $schedule->command('game:sync:characters --mode=bulk')
        ->cron($gameDriverConfig->characterBulkSchedule())
        ->withoutOverlapping(max(1, intdiv($gameDriverConfig->lockSeconds() + 59, 60)));
}

if ($gameDriverConfig->characterDeltaEnabled()) {
    $schedule->command('game:sync:characters --mode=delta')
        ->cron($gameDriverConfig->characterDeltaSchedule())
        ->withoutOverlapping(max(1, intdiv($gameDriverConfig->lockSeconds() + 59, 60)));
}

if ($gameDriverConfig->onlineEnabled()) {
    $schedule->command('game:sync:online')
        ->cron($gameDriverConfig->onlineSchedule())
        ->withoutOverlapping(max(1, intdiv($gameDriverConfig->lockSeconds() + 59, 60)));
}

$schedule->command('game:bans:dispatch-notifications')->everyMinute()->withoutOverlapping(5);
$schedule->command('game:guilds:dispatch-invitation-mail')->everyMinute()->withoutOverlapping(5);
if (config('game-bridge.enabled')) {
    $schedule->command('game:guilds:dispatch-activity')->everyTenSeconds()->withoutOverlapping(1);
}
$schedule->command('game:guilds:cleanup-images')->hourly()->withoutOverlapping(10);
if (config('game-bridge.enabled')) {
    $schedule->command('game:bridge:reconcile')->everyTenSeconds()->withoutOverlapping(1);
}
$schedule->command('game:guilds:expire-requests')->everyFiveMinutes()->withoutOverlapping(5);
$schedule->command('game:guilds:process-wars')->everyMinute()->withoutOverlapping(5);
$schedule->command('game:guilds:process-lifecycle')->everyMinute()->withoutOverlapping(10);
$schedule->command('game:characters:cleanup-images')->hourly()->withoutOverlapping(10);
$schedule->command('game:characters:process-deletions')
    ->cron(app(CharacterDeletionConfiguration::class)->schedule())->withoutOverlapping(5);

if (app(GameBanConfiguration::class)->syncEnabled()) {
    $schedule->command('game:sync:account-bans')
        ->cron((string) config('game-account-bans.schedule', '*/5 * * * *'))->withoutOverlapping(5);
}

if (app(GameServerStatus::class)->configured()) {
    $schedule->command('game:server:check-status')->everyMinute()->withoutOverlapping(1);
}

$deathConfig = app(GameDeathsConfiguration::class);
if ($deathConfig->syncEnabled() && app(SynchronizeGameDeathSnapshot::class)->isSupported()) {
    $schedule->command('game:sync:deaths')
        ->cron($deathConfig->schedule())
        ->withoutOverlapping(max(1, intdiv($gameDriverConfig->lockSeconds() + 59, 60)));
}

if ($gameAccountConfig->enabled() && $gameAccountConfig->reconciliationEnabled()) {
    $schedule->command('game:accounts:reconcile')
        ->cron($gameAccountConfig->reconciliationSchedule())
        ->withoutOverlapping();
}

// Importing stays a manual command; only link delivery is scheduled, and only once an operator has
// reviewed the records that the import parked.
if ($gameAccountConfig->enabled() && $reconstructionConfig->enabled()) {
    $schedule->command('game:accounts:send-reconstruction-links')
        ->cron($reconstructionConfig->schedule())
        ->withoutOverlapping();
}
