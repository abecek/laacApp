<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Account\Events\PublicUserRegistered;
use App\Application\Auth\Listeners\RecordAdminUserLoginEvent;
use App\Application\Auth\Listeners\SendPublicUserEmailVerificationListener;
use App\Application\Content\PublicPostReaderInterface;
use App\Domain\GameAccount\GameAccountProvisionerInterface;
use App\Domain\Theme\ThemeViewResolverInterface;
use App\Http\Middleware\SetPublicLocale;
use App\Infrastructure\Content\EloquentPublicPostReader;
use App\Infrastructure\GameAccount\NullGameAccountProvisioner;
use App\Infrastructure\Theme\BladeThemeViewResolver;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CorrelationContext::class);
        $this->app->bind(PublicPostReaderInterface::class, EloquentPublicPostReader::class);
        $this->app->bind(GameAccountProvisionerInterface::class, NullGameAccountProvisioner::class);
        $this->app->bind(ThemeViewResolverInterface::class, BladeThemeViewResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(Dispatcher $events): void
    {
        Livewire::addPersistentMiddleware([SetPublicLocale::class]);

        $events->listen(PublicUserRegistered::class, SendPublicUserEmailVerificationListener::class);
        $events->listen(Login::class, RecordAdminUserLoginEvent::class);
    }
}
