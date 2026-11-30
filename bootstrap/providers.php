<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\GameDriverServiceProvider;
use App\Providers\SettingsServiceProvider;

return [
    AppServiceProvider::class,
    GameDriverServiceProvider::class,
    AdminPanelProvider::class,
    SettingsServiceProvider::class,
];
