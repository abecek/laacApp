<?php

declare(strict_types=1);

use App\Application\Downloads\UploadRelease;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('downloads:purge-expired', function (): void {
    app(UploadRelease::class)->purgeExpired();
});

app()->afterResolving(Schedule::class, static function (Schedule $schedule): void {
    require __DIR__.'/schedule.php';
});
