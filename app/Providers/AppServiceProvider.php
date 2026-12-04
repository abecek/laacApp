<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Account\Events\PublicUserRegistered;
use App\Application\Auth\AdminTwoFactorConfiguration;
use App\Application\Auth\Listeners\RecordAdminUserLoginEvent;
use App\Application\Auth\Listeners\SendPublicUserEmailVerificationListener;
use App\Application\Auth\PublicTwoFactorConfiguration;
use App\Application\Content\ContentMediaConfiguration;
use App\Application\Content\Events\ContentEntryPublished;
use App\Application\Content\Listeners\InvalidateNavigationCache;
use App\Application\Content\ManagedMediaReferenceCatalog;
use App\Application\Content\MediaAssetUsageCatalog;
use App\Application\Content\PublicPostReaderInterface;
use App\Application\Content\SeoPageCatalog;
use App\Application\Content\SystemSeoMetadataReaderInterface;
use App\Application\Database\DatabaseSnapshotProcessRunnerInterface;
use App\Application\GameAccount\GameAccountConfiguration;
use App\Application\GameCharacter\Highscores\PublicHighscoreConfiguration;
use App\Application\GameCharacter\Online\ReadPublicOnlineSnapshot;
use App\Application\GameCharacter\Profiles\PublicCharacterConfiguration;
use App\Application\GameCharacter\PublicGameWorldRegistry;
use App\Application\GameDriver\GameDeathsConfiguration;
use App\Application\GameDriver\GameOnlineConfiguration;
use App\Application\GameDriver\GameServerStatus;
use App\Application\ItemShop\Payments\PointPaymentGateway;
use App\Application\ItemShop\Payments\PointPaymentGateways;
use App\Application\ItemShop\Payments\Stripe\StripeCheckoutApi;
use App\Application\ItemShop\Payments\Stripe\StripeCheckoutReadProbe;
use App\Application\ItemShop\Payments\Stripe\StripePaymentGateway;
use App\Application\Security\ContentSecurityPolicyConfiguration;
use App\Application\Security\HttpRequestTrustConfiguration;
use App\Application\Security\SecurityOperationsLogConfiguration;
use App\Domain\GameDatabase\Contracts\GameDatabaseConnectionProbeInterface;
use App\Domain\GameDatabase\Contracts\GameDatabaseTunnelProbeInterface;
use App\Domain\GameDriver\Contracts\GameServerStatusProbeInterface;
use App\Domain\Security\HumanChallengeVerifierInterface;
use App\Domain\Theme\Contracts\ThemeViewResolverInterface;
use App\Filament\Auth\AdminLogoutController;
use App\Http\Middleware\AuthenticatePublicSession;
use App\Http\Middleware\EnsurePublicTwoFactorEnrolled;
use App\Http\Middleware\EnsurePublicUserIsActive;
use App\Http\Middleware\SetPublicLocale;
use App\Http\Middleware\SetPublicThemePreview;
use App\Infrastructure\Content\AgreementMediaReferenceSource;
use App\Infrastructure\Content\AgreementMediaUsageSource;
use App\Infrastructure\Content\AgreementSeoPageProvider;
use App\Infrastructure\Content\ContentEntryMediaReferenceSource;
use App\Infrastructure\Content\ContentEntryMediaUsageSource;
use App\Infrastructure\Content\ContentSeoPageProvider;
use App\Infrastructure\Content\EloquentPublicPostReader;
use App\Infrastructure\Content\EloquentSystemSeoMetadataReader;
use App\Infrastructure\Content\GalleryMediaUsageSource;
use App\Infrastructure\Content\GallerySeoPageProvider;
use App\Infrastructure\Content\MediaLibraryReferenceSource;
use App\Infrastructure\Content\PublicThemeMediaUsageSource;
use App\Infrastructure\Content\ShopProductMediaUsageSource;
use App\Infrastructure\Content\SystemSeoPageProvider;
use App\Infrastructure\Database\MariaDbSnapshotProcessRunner;
use App\Infrastructure\GameDatabase\LaravelGameDatabaseConnectionProbe;
use App\Infrastructure\GameDatabase\SshForwardedDatabaseProbe;
use App\Infrastructure\GameDriver\TsqpGameServerStatusProbe;
use App\Infrastructure\ItemShop\Stripe\HttpStripeCheckoutReadProbe;
use App\Infrastructure\ItemShop\Stripe\StripeCheckoutClient;
use App\Infrastructure\Security\CloudflareTurnstileVerifier;
use App\Infrastructure\Theme\BladeThemeViewResolver;
use App\Support\Correlation\CorrelationContext;
use Filament\Auth\Http\Controllers\LogoutController as FilamentLogoutController;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;
use libphonenumber\PhoneNumberUtil;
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
        $this->registerPaymentGateways();
        $this->app->scoped(CorrelationContext::class);
        $this->app->singleton(
            PhoneNumberUtil::class,
            static fn (): PhoneNumberUtil => PhoneNumberUtil::getInstance(),
        );
        // Filament's logout controller flushes the whole session, which would also end a concurrent public login
        // in the shared session cookie. Swap it for the guard-scoped one.
        $this->app->bind(FilamentLogoutController::class, AdminLogoutController::class);
        $this->app->bind(PublicPostReaderInterface::class, EloquentPublicPostReader::class);
        $this->app->bind(SystemSeoMetadataReaderInterface::class, EloquentSystemSeoMetadataReader::class);
        $this->app->bind(DatabaseSnapshotProcessRunnerInterface::class, MariaDbSnapshotProcessRunner::class);
        $this->app->bind(ManagedMediaReferenceCatalog::class, fn (): ManagedMediaReferenceCatalog => (
            new ManagedMediaReferenceCatalog([
                $this->app->make(ContentEntryMediaReferenceSource::class),
                $this->app->make(AgreementMediaReferenceSource::class),
                $this->app->make(MediaLibraryReferenceSource::class),
            ], $this->app->make(ContentMediaConfiguration::class))
        ));
        $this->app->bind(MediaAssetUsageCatalog::class, fn (): MediaAssetUsageCatalog => (
            new MediaAssetUsageCatalog([
                $this->app->make(ContentEntryMediaUsageSource::class),
                $this->app->make(AgreementMediaUsageSource::class),
                $this->app->make(GalleryMediaUsageSource::class),
                $this->app->make(PublicThemeMediaUsageSource::class),
                $this->app->make(ShopProductMediaUsageSource::class),
            ])
        ));
        $this->app->bind(SeoPageCatalog::class, fn (): SeoPageCatalog => new SeoPageCatalog([
            $this->app->make(SystemSeoPageProvider::class),
            $this->app->make(AgreementSeoPageProvider::class),
            $this->app->make(ContentSeoPageProvider::class),
            $this->app->make(GallerySeoPageProvider::class),
        ]));
        $this->app->bind(
            GameDatabaseConnectionProbeInterface::class,
            LaravelGameDatabaseConnectionProbe::class,
        );
        $this->app->bind(GameDatabaseTunnelProbeInterface::class, SshForwardedDatabaseProbe::class);
        $this->app->bind(GameServerStatusProbeInterface::class, TsqpGameServerStatusProbe::class);
        $this->app->bind(HumanChallengeVerifierInterface::class, CloudflareTurnstileVerifier::class);
        $this->app->bind(ThemeViewResolverInterface::class, BladeThemeViewResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(
        Dispatcher $events,
        HttpRequestTrustConfiguration $requestTrust,
        ContentSecurityPolicyConfiguration $cspConfiguration,
        SecurityOperationsLogConfiguration $securityLogConfig,
        AdminTwoFactorConfiguration $adminMfaConfig,
        PublicTwoFactorConfiguration $publicMfaConfig,
        GameAccountConfiguration $gameAccountConfig,
        PublicCharacterConfiguration $characterConfig,
        PublicGameWorldRegistry $gameWorlds,
    ): void {
        $requestTrust->ensureIsValid();
        $cspConfiguration->ensureIsValid();
        $securityLogConfig->ensureIsValid();
        $adminMfaConfig->ensureIsValid();
        $publicMfaConfig->ensureIsValid();
        $gameAccountConfig->validateSettings();
        $characterConfig->ensureIsValid();
        $this->app->make(GameOnlineConfiguration::class)->ensureIsValid();
        $this->app->make(GameDeathsConfiguration::class)->ensureIsValid();
        $gameWorlds->ensureIsValid();
        View::composer('themes.*.partials.online-status', function (BladeView $view): void {
            $view->with('onlinePlayerCount', $this->app->make(ReadPublicOnlineSnapshot::class)->latestCount());
            $view->with('gameServerResponds', $this->app->make(GameServerStatus::class)->cached());
        });

        // Profile extensions register during boot; validate their operator settings after all providers finish.
        $this->app->booted(function (): void {
            $highscores = $this->app->make(PublicHighscoreConfiguration::class);
            $highscores->maximumResults();
            $highscores->defaultCategory();
        });

        RateLimiter::for(
            'csp-reports',
            static fn (Request $request): Limit => Limit::perMinute(
                $cspConfiguration->reportRateLimitPerMinute(),
            )->by($request->ip() ?? 'unknown'),
        );

        RateLimiter::for(
            'public-character-profile',
            static fn (Request $request): Limit|Unlimited => $characterConfig->profileRateLimitEnabled()
                ? Limit::perMinute($characterConfig->profileRateLimitPerMinute())
                    ->by(hash('sha256', $request->ip() ?? 'unknown'))
                : Limit::none(),
        );

        Livewire::addPersistentMiddleware([
            AuthenticatePublicSession::class,
            EnsurePublicUserIsActive::class,
            EnsurePublicTwoFactorEnrolled::class,
            SetPublicLocale::class,
            SetPublicThemePreview::class,
        ]);

        $events->listen(PublicUserRegistered::class, SendPublicUserEmailVerificationListener::class);
        $events->listen(Login::class, RecordAdminUserLoginEvent::class);
        $events->listen(ContentEntryPublished::class, InvalidateNavigationCache::class);
    }

    /** Register payment adapters under the shared contract so their checkout options can coexist. */
    private function registerPaymentGateways(): void
    {
        $this->app->bind(StripeCheckoutApi::class, StripeCheckoutClient::class);
        $this->app->bind(StripeCheckoutReadProbe::class, HttpStripeCheckoutReadProbe::class);
        $this->app->tag([StripePaymentGateway::class], PointPaymentGateway::class);
        $this->app->bind(
            PointPaymentGateways::class,
            fn (): PointPaymentGateways => new PointPaymentGateways($this->app->tagged(PointPaymentGateway::class)),
        );
    }
}
