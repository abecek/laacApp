<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Theme\ThemeViewResolverInterface;
use App\Infrastructure\Theme\BladeThemeViewResolver;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CorrelationContext::class);
        $this->app->bind(ThemeViewResolverInterface::class, BladeThemeViewResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
