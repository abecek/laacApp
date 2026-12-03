<?php

declare(strict_types=1);

use App\Application\Admin\AdminPanelPath;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Security\ContentSecurityPolicyConfiguration;
use App\Application\Theme\InstalledPublicThemes;
use App\Application\Theme\PublicThemePreview;
use App\Http\Controllers\Admin\AdminActivationController;
use App\Http\Controllers\Admin\AdminCharacterImageController;
use App\Http\Controllers\Admin\AdminGuildAvatarController;
use App\Http\Controllers\Admin\Consent\AdminAgreementPreviewController;
use App\Http\Controllers\Admin\Content\AdminContentPreviewController;
use App\Http\Controllers\Admin\Content\GalleryPreviewController;
use App\Http\Controllers\Admin\DownloadApiTokenController;
use App\Http\Controllers\Admin\DownloadsController;
use App\Http\Controllers\Admin\Support\AdminSupportTicketAttachmentPreviewController;
use App\Http\Controllers\Public\Account\PublicAccountAgreementAcceptController;
use App\Http\Controllers\Public\Account\PublicAccountAgreementController;
use App\Http\Controllers\Public\Account\PublicAccountCharacterImageController;
use App\Http\Controllers\Public\Account\PublicAccountDashboardController;
use App\Http\Controllers\Public\Account\PublicAccountEmailController;
use App\Http\Controllers\Public\Account\PublicAccountPasswordController;
use App\Http\Controllers\Public\Account\PublicAccountProfileController;
use App\Http\Controllers\Public\Account\PublicAccountSecurityController;
use App\Http\Controllers\Public\Account\PublicAccountSupportAttachmentPreviewController;
use App\Http\Controllers\Public\Account\PublicAccountSupportCreateController;
use App\Http\Controllers\Public\Account\PublicAccountSupportIndexController;
use App\Http\Controllers\Public\Account\PublicAccountSupportShowController;
use App\Http\Controllers\Public\Account\PublicAgreementPreferenceController;
use App\Http\Controllers\Public\Account\PublicCharacterCreateController;
use App\Http\Controllers\Public\Account\PublicCharacterDeleteController;
use App\Http\Controllers\Public\Account\PublicCharacterRenameController;
use App\Http\Controllers\Public\Account\PublicPasswordChangeController;
use App\Http\Controllers\Public\Account\PublicPasswordChangeShowController;
use App\Http\Controllers\Public\Account\PublicRecoveryKeyChangeReportController;
use App\Http\Controllers\Public\Account\PublicTwoFactorSetupController;
use App\Http\Controllers\Public\Auth\PublicEmailChangeConfirmController;
use App\Http\Controllers\Public\Auth\PublicEmailChangeConfirmShowController;
use App\Http\Controllers\Public\Auth\PublicEmailChangeSecurityController;
use App\Http\Controllers\Public\Auth\PublicEmailVerificationConfirmController;
use App\Http\Controllers\Public\Auth\PublicEmailVerificationController;
use App\Http\Controllers\Public\Auth\PublicEmailVerificationResendController;
use App\Http\Controllers\Public\Auth\PublicGameAccountReconstructionController;
use App\Http\Controllers\Public\Auth\PublicGameAccountReconstructionShowController;
use App\Http\Controllers\Public\Auth\PublicLoginController;
use App\Http\Controllers\Public\Auth\PublicLogoutController;
use App\Http\Controllers\Public\Auth\PublicLogoutMethodNotAllowedController;
use App\Http\Controllers\Public\Auth\PublicPasswordForgotController;
use App\Http\Controllers\Public\Auth\PublicPasswordForgotSubmitController;
use App\Http\Controllers\Public\Auth\PublicPasswordResetController;
use App\Http\Controllers\Public\Auth\PublicPasswordResetShowController;
use App\Http\Controllers\Public\Auth\PublicRecoveryKeyEmailChangeController;
use App\Http\Controllers\Public\Auth\PublicRegisterController;
use App\Http\Controllers\Public\Auth\PublicTwoFactorRecoveryController;
use App\Http\Controllers\Public\Auth\PublicTwoFactorResetCancellationController;
use App\Http\Controllers\Public\Content\PublicChangelogIndexController;
use App\Http\Controllers\Public\Content\PublicChangelogShowController;
use App\Http\Controllers\Public\Content\PublicCmsPageController;
use App\Http\Controllers\Public\Content\PublicHomeController;
use App\Http\Controllers\Public\Content\PublicNewsIndexController;
use App\Http\Controllers\Public\Content\PublicNewsShowController;
use App\Http\Controllers\Public\Content\PublicRobotsController;
use App\Http\Controllers\Public\DownloadReleaseController;
use App\Http\Controllers\Public\GameCharacter\PublicCharacterDeathsController;
use App\Http\Controllers\Public\GameCharacter\PublicCharacterHighscoresController;
use App\Http\Controllers\Public\GameCharacter\PublicCharacterImageController;
use App\Http\Controllers\Public\GameCharacter\PublicCharacterIndexController;
use App\Http\Controllers\Public\GameCharacter\PublicCharacterOnlineController;
use App\Http\Controllers\Public\GameCharacter\PublicCharacterShowController;
use App\Http\Controllers\Public\GameGuild\PublicGuildAvatarController;
use App\Http\Controllers\Public\GameGuild\PublicGuildController;
use App\Http\Controllers\Public\GameHouse\PublicHouseController;
use App\Http\Controllers\Public\Localization\PublicLocaleSwitchController;
use App\Http\Controllers\Public\PublicDownloadsController;
use App\Http\Controllers\Public\PublicGalleryController;
use App\Http\Controllers\Public\PublicItemShopController;
use App\Http\Controllers\Public\PublicPointPaymentController;
use App\Http\Controllers\Public\Server\PublicServerRulesController;
use App\Http\Controllers\Public\Support\PublicGuestSupportAttachmentPreviewController;
use App\Http\Controllers\Public\Support\PublicGuestSupportShowController;
use App\Http\Controllers\Public\Support\PublicSupportController;
use App\Http\Controllers\Security\CspViolationReportController;
use App\Http\Middleware\AuthenticateAdminSession;
use App\Http\Middleware\AuthenticatePublicSession;
use App\Http\Middleware\EnsureAdminSessionIsCurrent;
use App\Http\Middleware\EnsurePublicTwoFactorEnrolled;
use App\Http\Middleware\EnsurePublicUserIsActive;
use App\Http\Middleware\EnsureRequiredAgreementsAccepted;
use App\Http\Middleware\SetPublicLocale;
use App\Http\Middleware\SetPublicThemePreview;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

$adminPanelPath = app(AdminPanelPath::class)->path();
$publicLocalePattern = app(PublicLocaleRegistry::class)->routePattern();
$cspConfiguration = app(ContentSecurityPolicyConfiguration::class);

if ($cspConfiguration->reportingEnabled()) {
    Route::post($cspConfiguration->reportEndpointPath(), CspViolationReportController::class)
        ->middleware('throttle:csp-reports')
        ->withoutMiddleware([
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
        ])
        ->name('security.csp.report');
}

Route::get('/character-images/{image}', PublicCharacterImageController::class)
    ->where('image', '[0-9A-HJKMNP-TV-Z]{26}')->name('character-images.show');

Route::get('/downloads/files/{resourceKey}/{version}', [DownloadReleaseController::class, 'file'])
    ->middleware('throttle:240,1')->name('downloads.file');

Route::get('/gallery/{album}/images/{asset}/{variant}', [PublicGalleryController::class, 'image'])
    ->whereUuid('asset')->whereIn('variant', ['thumbnail', 'original'])->name('gallery.image');

$registerPublicRoutes = static function (bool $preview = false): void {
    Route::get('/downloads', PublicDownloadsController::class)->name('downloads.index');
    Route::get('/gallery', [PublicGalleryController::class, 'index'])->name('gallery.index');
    Route::get('/gallery/{album}', [PublicGalleryController::class, 'album'])
        ->where('album', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('gallery.album');
    Route::get('/houses', [PublicHouseController::class, 'index'])
        ->middleware('throttle:60,1')->name('houses.index');
    Route::get('/houses/{houseId}', [PublicHouseController::class, 'show'])
        ->whereNumber('houseId')->middleware('throttle:60,1')->name('houses.show');
    Route::get('/guilds', [PublicGuildController::class, 'index'])
        ->middleware('throttle:60,1')->name('guilds.index');
    Route::get('/guilds/wars', [PublicGuildController::class, 'wars'])
        ->middleware('throttle:60,1')->name('guilds.wars');
    Route::get('/guilds/wars/{warId}', [PublicGuildController::class, 'war'])
        ->whereNumber('warId')->middleware('throttle:60,1')->name('guilds.war');
    if (! $preview) {
        Route::get('/guilds/images/{image}', PublicGuildAvatarController::class)
            ->where('image', '[0-9A-HJKMNP-TV-Z]{26}')->name('guilds.avatar');
    }
    Route::get('/guilds/{guildId}', [PublicGuildController::class, 'show'])
        ->whereNumber('guildId')->middleware('throttle:60,1')->name('guilds.show');
    Route::get('/account/guilds/create', [PublicGuildController::class, 'create'])
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.guilds.create');
    Route::get('/account/guilds/{guildId}/manage',
        [PublicGuildController::class, 'manage'])
        ->whereNumber('guildId')
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.guilds.manage');
    Route::get('/account/guilds/{guildId}/recruitment', [PublicGuildController::class, 'recruitment'])
        ->whereNumber('guildId')
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.guilds.recruitment');
    Route::get('/account/guilds/{guildId}/members', [PublicGuildController::class, 'members'])
        ->whereNumber('guildId')->middleware(['auth', EnsureRequiredAgreementsAccepted::class,
            EnsurePublicTwoFactorEnrolled::class, 'throttle:60,1'])->name('account.guilds.members');
    // Public static pages.
    Route::get('/', PublicHomeController::class)
        ->name('home');
    Route::get('/server-rules', PublicServerRulesController::class)
        ->name('server.rules');
    Route::get('/news', PublicNewsIndexController::class)
        ->name('news.index');
    Route::get('/news/{slug}', PublicNewsShowController::class)
        ->name('news.show');
    Route::get('/changelog', PublicChangelogIndexController::class)
        ->name('changelog.index');
    Route::get('/changelog/{slug}', PublicChangelogShowController::class)
        ->name('changelog.show');
    Route::get('/characters', PublicCharacterIndexController::class)
        ->name('characters.index');
    Route::get('/highscores', PublicCharacterHighscoresController::class)
        ->name('characters.highscores');
    Route::get('/characters/online', PublicCharacterOnlineController::class)->name('characters.online');
    Route::get('/characters/deaths', PublicCharacterDeathsController::class)->name('characters.deaths');
    Route::get('/characters/{characterName}', PublicCharacterShowController::class)
        ->middleware('throttle:public-character-profile')
        ->where('characterName', '[^/]+')
        ->name('characters.show');

    // Public support entrypoint and guest thread access.
    Route::get('/support', PublicSupportController::class)
        ->name('support.index');
    Route::get('/support/thread/{ticket}/{token}', PublicGuestSupportShowController::class)
        ->name('support.thread.show');
    if (! $preview) {
        Route::get(
            '/support/thread/{ticket}/{token}/attachments/{attachment}/preview',
            PublicGuestSupportAttachmentPreviewController::class,
        )
            ->name('support.thread.attachments.preview');
    }

    // Public authentication and recovery.
    Route::get('/login', PublicLoginController::class)
        ->middleware('guest')
        ->name('login.show');
    Route::get('/logout', PublicLogoutMethodNotAllowedController::class)
        ->name('logout.method-not-allowed');
    Route::post('/logout', PublicLogoutController::class)
        ->middleware('auth')
        ->name('logout');
    Route::get('/register', PublicRegisterController::class)
        ->middleware('guest')
        ->name('register.show');
    Route::get('/forgot-password', PublicPasswordForgotController::class)
        ->middleware('guest')
        ->name('password.request');
    Route::post('/forgot-password', PublicPasswordForgotSubmitController::class)
        ->middleware('guest')
        ->name('password.email');
    Route::get('/reset-password/{user}/{token}', PublicPasswordResetShowController::class)
        ->middleware('guest')
        ->name('password.reset');
    Route::post('/reset-password/{user}/{token}', PublicPasswordResetController::class)
        ->middleware('guest')
        ->name('password.update');
    // Keyed by the token digest only: a reconstruction record is not an identity, and binding its id
    // would expose an enumerable identifier for accounts that have no LAAC user yet.
    Route::get('/recover-account/{token}', PublicGameAccountReconstructionShowController::class)
        ->middleware('guest')
        ->name('game-account.reconstruct.show');
    Route::post('/recover-account/{token}', PublicGameAccountReconstructionController::class)
        ->middleware('guest')
        ->name('game-account.reconstruct.store');
    Route::get('/recovery-key/change-email', PublicRecoveryKeyEmailChangeController::class)
        ->middleware('guest')
        ->name('recovery-key.email-change.show');
    Route::get('/two-factor/recovery', PublicTwoFactorRecoveryController::class)
        ->middleware('guest')
        ->name('two-factor.recovery.show');
    Route::get(
        '/two-factor/recovery/{resetRequest}/cancel/{token}',
        [PublicTwoFactorResetCancellationController::class, 'show'],
    )->name('two-factor.recovery.cancel.show');
    Route::post(
        '/two-factor/recovery/{resetRequest}/cancel/{token}',
        [PublicTwoFactorResetCancellationController::class, 'store'],
    )->name('two-factor.recovery.cancel.store');
    Route::get(
        '/recovery-key/change/{changeRequest}/report/{token}',
        [PublicRecoveryKeyChangeReportController::class, 'showWithToken'],
    )
        ->name('recovery-key.change.report.show');
    Route::post(
        '/recovery-key/change/{changeRequest}/report/{token}',
        [PublicRecoveryKeyChangeReportController::class, 'storeWithToken'],
    )
        ->name('recovery-key.change.report.store');

    // Email verification and password-change confirmation links.
    Route::get(
        '/account/password/confirm/{user}/{token}',
        PublicPasswordChangeShowController::class,
    )
        ->name('account.password.confirm.show');
    Route::post(
        '/account/password/confirm/{user}/{token}',
        PublicPasswordChangeController::class,
    )
        ->name('account.password.confirm');
    Route::get(
        '/account/email-change/{emailChangeRequest}/confirm/{token}',
        PublicEmailChangeConfirmShowController::class,
    )
        ->name('account.email.confirm.show');
    Route::post(
        '/account/email-change/{emailChangeRequest}/confirm/{token}',
        PublicEmailChangeConfirmController::class,
    )
        ->name('account.email.confirm');
    Route::get(
        '/account/email-change/{emailChangeRequest}/security/{token}',
        [PublicEmailChangeSecurityController::class, 'show'],
    )
        ->name('account.email.security.show');
    Route::post(
        '/account/email-change/{emailChangeRequest}/security/{token}',
        [PublicEmailChangeSecurityController::class, 'store'],
    )
        ->name('account.email.security.store');
    Route::get('/verify-email/resend', PublicEmailVerificationResendController::class)
        ->middleware('guest')
        ->name('verification.resend.show');
    Route::get('/verify-email/{user}/{token}', PublicEmailVerificationController::class)
        ->name('verification.verify');
    Route::post('/verify-email/{user}/{token}', PublicEmailVerificationConfirmController::class)
        ->name('verification.confirm');

    Route::get('/shop', [PublicItemShopController::class, 'index'])
        ->middleware('throttle:60,1')->name('shop.index');
    if (! $preview) {
        Route::get('/shop/images/{image}', [PublicItemShopController::class, 'image'])
            ->where('image', '[0-9A-Za-z_-]+\.(?:png|webp|gif|jpe?g)')->name('shop.image');
    }

    $pointPurchaseMiddleware = ['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class];
    Route::get('/shop/points', [PublicPointPaymentController::class, 'index'])
        ->middleware($pointPurchaseMiddleware)->name('shop.points');
    Route::post('/shop/points/{pack}', [PublicPointPaymentController::class, 'checkout'])
        ->whereNumber('pack')->middleware([...$pointPurchaseMiddleware, 'throttle:10,1'])->name('shop.points.checkout');
    Route::get('/account/point-purchases', [PublicPointPaymentController::class, 'history'])
        ->middleware($pointPurchaseMiddleware)->name('account.point-purchases');

    // Authenticated public account area.
    Route::get('/account/purchases', [PublicItemShopController::class, 'history'])
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.purchases');
    Route::get('/account/two-factor', PublicTwoFactorSetupController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class])
        ->name('account.two-factor.setup');
    Route::get('/account/characters/create', PublicCharacterCreateController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.characters.create');
    if (! $preview) {
        Route::get('/account/character-images/{image}', PublicAccountCharacterImageController::class)
            ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
            ->name('account.character-images.show');
    }
    Route::get('/account/characters/{characterId}/delete', PublicCharacterDeleteController::class)
        ->where('characterId', '[1-9][0-9]{0,17}')
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.characters.delete');
    Route::get('/account/character-name', [PublicCharacterRenameController::class, 'show'])
        ->middleware('auth')->name('account.characters.rename.show');
    Route::post('/account/character-name/{hold}', [PublicCharacterRenameController::class, 'store'])
        ->where('hold', '[0-9A-HJKMNP-TV-Z]{26}')->middleware(['auth', 'throttle:6,1'])
        ->name('account.characters.rename.store');
    Route::get('/account', PublicAccountDashboardController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.dashboard');
    Route::get('/account/profile', PublicAccountProfileController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.profile.edit');
    Route::get('/account/password', PublicAccountPasswordController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.password.edit');
    Route::get('/account/security/email', PublicAccountEmailController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.email.edit');
    Route::get('/account/security', PublicAccountSecurityController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.security');
    Route::post(
        '/account/security/recovery-key-change/{changeRequest}/report',
        [PublicRecoveryKeyChangeReportController::class, 'store'],
    )
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.security.recovery-key-change.report');
    Route::get(
        '/account/security/recovery-key-change/{changeRequest}/report',
        [PublicRecoveryKeyChangeReportController::class, 'show'],
    )
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.security.recovery-key-change.report.show');
    Route::get('/account/agreements', PublicAccountAgreementController::class)
        ->middleware('auth')
        ->name('account.agreements.index');
    Route::post('/account/agreements', PublicAccountAgreementAcceptController::class)
        ->middleware('auth')
        ->name('account.agreements.accept');
    Route::get('/account/agreement-preferences', PublicAgreementPreferenceController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.agreement-preferences');

    // Authenticated public support area.
    Route::get('/account/support', PublicAccountSupportIndexController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.support.index');
    Route::get('/account/support/create', PublicAccountSupportCreateController::class)
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.support.create');
    if (! $preview) {
        Route::get(
            '/account/support/attachments/{attachment}/preview',
            PublicAccountSupportAttachmentPreviewController::class,
        )
            ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
            ->name('account.support.attachments.preview');
    }
    Route::get(
        '/account/support/{ticket}',
        PublicAccountSupportShowController::class,
    )
        ->middleware(['auth', EnsureRequiredAgreementsAccepted::class, EnsurePublicTwoFactorEnrolled::class])
        ->name('account.support.show');

    Route::get('/pages/{slug}', PublicCmsPageController::class)
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('pages.show');
};

$registerPublicPortal = static function (bool $preview = false) use ($publicLocalePattern, $registerPublicRoutes): void {
    $registerPages = static fn () => $registerPublicRoutes($preview);
    Route::middleware(SetPublicLocale::class)->group($registerPages);

    Route::prefix('{locale}')
        ->where(['locale' => $publicLocalePattern])
        ->name('localized.')
        ->middleware(SetPublicLocale::class)
        ->group($registerPages);

    Route::post('/language/{locale}', PublicLocaleSwitchController::class)
        ->where(['locale' => $publicLocalePattern])
        ->name('locale.switch');
};

Route::middleware([
    AuthenticatePublicSession::class,
    EnsurePublicUserIsActive::class,
])->group(function () use ($registerPublicPortal): void {
    Route::get('/robots.txt', PublicRobotsController::class)->name('robots');
    $registerPublicPortal();
});

// Admin activation and support attachment preview.
Route::get(
    '/{adminPanelPath}/activate/{adminUser}/{token}',
    AdminActivationController::class,
)
    ->name('admin.activation.activate');

Route::middleware([
    AuthenticateAdminSession::class,
    'auth:admin',
    EnsureAdminSessionIsCurrent::class,
])->group(function () use ($adminPanelPath): void {
    Route::get('/'.$adminPanelPath.'/gallery-preview/{album}', [GalleryPreviewController::class, 'album'])
        ->whereNumber('album')->name('admin.gallery.album');
    Route::get('/'.$adminPanelPath.'/gallery-images/{asset}/{variant}', [GalleryPreviewController::class, 'image'])
        ->whereUuid('asset')->whereIn('variant', ['thumbnail', 'original'])->name('admin.gallery.asset');
    Route::prefix($adminPanelPath.'/download-operations')->name('admin.downloads.')->group(function (): void {
        Route::post('/resources/{id?}', [DownloadsController::class, 'resource'])
            ->whereNumber('id')->name('resource');
        Route::post('/resources/{id}/api-tokens', [DownloadApiTokenController::class, 'store'])
            ->whereNumber('id')->name('api-tokens.store');
        Route::delete('/resources/{id}/api-tokens/{tokenId}', [DownloadApiTokenController::class, 'destroy'])
            ->whereNumber(['id', 'tokenId'])->name('api-tokens.destroy');
        Route::post('/resources/{id}/releases/{releaseId?}', [DownloadsController::class, 'release'])
            ->whereNumber('id')->whereUlid('releaseId')->name('release');
        Route::post('/releases/{releaseId}/publication', [DownloadsController::class, 'publication'])
            ->whereUlid('releaseId')->name('publication');
        Route::post('/releases/{releaseId}/upload', [DownloadsController::class, 'start'])
            ->whereUlid('releaseId')->name('start');
        Route::post('/upload/{id?}', [DownloadsController::class, 'startForNewVersion'])
            ->whereNumber('id')->name('start-version');
        Route::post('/uploads/{uploadId}/chunk', [DownloadsController::class, 'append'])
            ->whereUuid('uploadId')->name('append');
        Route::post('/uploads/{uploadId}/finish', [DownloadsController::class, 'finish'])
            ->whereUuid('uploadId')->name('finish');
        Route::get('/releases/{releaseId}/preview', [DownloadsController::class, 'preview'])
            ->whereUlid('releaseId')->name('preview');
    });

    Route::get('/'.$adminPanelPath.'/guild-images/{image}', AdminGuildAvatarController::class)
        ->where('image', '[0-9A-HJKMNP-TV-Z]{26}')->name('admin.guild-images.show');
    Route::get('/'.$adminPanelPath.'/character-images/{image}', AdminCharacterImageController::class)
        ->name('admin.character-images.show');
    Route::get(
        '/'.$adminPanelPath.'/support-attachments/{attachment}/preview',
        AdminSupportTicketAttachmentPreviewController::class,
    )
        ->name('admin.support-attachments.preview');
    Route::get(
        '/'.$adminPanelPath.'/content-preview/{entry}/{locale}',
        AdminContentPreviewController::class,
    )
        ->middleware('signed')
        ->name('admin.content.preview');
    Route::get(
        '/'.$adminPanelPath.'/agreement-preview/{version}/{locale}',
        AdminAgreementPreviewController::class,
    )
        ->middleware('signed')
        ->name('admin.agreements.preview');
});

$unavailableThemePrefixes = ['api', 'build', 'storage', 'up', 'livewire(?:-[0-9a-f]+)?', $publicLocalePattern];
foreach (Route::getRoutes()->getRoutes() as $existingRoute) {
    $prefix = explode('/', $existingRoute->uri(), 2)[0];
    if ($prefix !== '' && ! str_starts_with($prefix, '{')) {
        $unavailableThemePrefixes[] = preg_quote($prefix, '/');
    }
}
$unavailableThemePrefixes[] = preg_quote($adminPanelPath, '/');
$themePattern = '(?!(?:'.implode('|', array_unique($unavailableThemePrefixes)).')(?:/|$))'.InstalledPublicThemes::NAME_PATTERN;

Route::prefix('{'.PublicThemePreview::PARAMETER.'}')
    ->where([PublicThemePreview::PARAMETER => $themePattern])
    ->name(PublicThemePreview::ROUTE_PREFIX)
    ->middleware([SetPublicThemePreview::class, AuthenticatePublicSession::class, EnsurePublicUserIsActive::class])
    ->group(static fn () => $registerPublicPortal(true));

// Preview aliases yield to ordinary routes, including routes registered after this file.
foreach (Route::getRoutes()->getRoutes() as $existingRoute) {
    if (str_starts_with($existingRoute->getName() ?? '', PublicThemePreview::ROUTE_PREFIX)) {
        $existingRoute->fallback();
    }
}
