<?php

declare(strict_types=1);

use App\Application\Auth\PublicAuthConfiguration;
use App\Application\Support\SupportConfiguration;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$supportConfig = app(SupportConfiguration::class);
$authConfig = app(PublicAuthConfiguration::class);

Schedule::command('accounts:activate-pending-recovery-keys')
    ->cron($authConfig->recoveryKeyChangeSchedule())
    ->withoutOverlapping();

if ($supportConfig->autoCloseResolvedTicketsEnabled()) {
    Schedule::command('support:tickets:auto-close-resolved')
        ->cron($supportConfig->autoCloseResolvedTicketsSchedule())
        ->withoutOverlapping();
}

if ($supportConfig->attachmentRetentionEnabled()) {
    Schedule::command('support:tickets:apply-attachment-retention')
        ->cron($supportConfig->attachmentRetentionSchedule())
        ->withoutOverlapping();
}
