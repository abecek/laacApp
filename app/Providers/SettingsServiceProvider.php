<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Settings\SettingsBridgeStatus;
use App\Application\Settings\SettingsSnapshot;
use App\Infrastructure\Settings\SettingsConfigRepository;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Mail\MailManager;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\ServiceProvider;

final class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SettingsSnapshot::class);
        $this->app->scoped(SettingsBridgeStatus::class);
        $this->app->extend('config', fn (Repository $config): SettingsConfigRepository => new SettingsConfigRepository(
            $config->all(),
            fn (): SettingsSnapshot => $this->app->make(SettingsSnapshot::class),
        ));
    }

    public function boot(Dispatcher $events): void
    {
        $this->app->booted(function (): void {
            $config = $this->app->make('config');
            $config->enable();
        });
        $events->listen(JobProcessing::class, function (): void {
            $this->app->make(SettingsSnapshot::class)->clear();
            if ($this->app->resolved('mail.manager')) {
                /** @var MailFactory $manager */
                $manager = $this->app->make('mail.manager');
                if ($manager instanceof MailManager) {
                    $manager->forgetMailers();
                }
            }
        });
    }
}
