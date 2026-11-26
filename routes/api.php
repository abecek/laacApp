<?php

declare(strict_types=1);

use App\Http\Controllers\Public\DownloadReleaseController;
use App\Http\Middleware\AuthenticateDownloadApi;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/downloads')->middleware(['throttle:180,1', AuthenticateDownloadApi::class])->group(function (): void {
    Route::get('{resourceKey}/versions/latest', [DownloadReleaseController::class, 'latest'])
        ->name('downloads.api.latest');
    Route::get('{resourceKey}/versions/{version}', [DownloadReleaseController::class, 'version'])
        ->name('downloads.api.version');
    Route::get('{resourceKey}/latest', [DownloadReleaseController::class, 'latest']);
});
