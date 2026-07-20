<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Consent;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Auth\AdminPermissionKey;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Consent\AgreementVersion;
use App\Models\Consent\AgreementVersionTranslation;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class AdminAgreementPreviewController extends PublicThemeController
{
    public function __invoke(
        AgreementVersion $version,
        string $locale,
        AdminPermissionChecker $permissions,
        PublicLocaleRegistry $locales,
        ResolveThemeView $themeViews,
    ): Response {
        abort_unless($permissions->currentCan(AdminPermissionKey::AgreementsView), 403);
        abort_unless($locales->supports($locale), 404);
        $version->loadMissing(['agreement', 'translations']);
        $translation = $version->translations->firstWhere('locale', $locale);
        abort_unless($translation instanceof AgreementVersionTranslation, 404);
        app()->setLocale($locale);

        $previewLocales = $version->translations->mapWithKeys(
            fn (AgreementVersionTranslation $available): array => [
                $available->locale => [
                    'label' => $locales->get($available->locale)['name'],
                    'url' => URL::temporarySignedRoute(
                        'admin.agreements.preview',
                        now()->addMinutes(10),
                        ['version' => $version->getKey(), 'locale' => $available->locale],
                    ),
                ],
            ],
        )->all();

        $view = $this->renderThemePage($themeViews, 'agreements.preview', [
            'version' => $version,
            'translation' => $translation,
            'previewLocales' => $previewLocales,
            'activePreviewLocale' => $locale,
            'publicLocalization' => [
                'active' => [...$locales->get($locale), 'code' => $locale],
                'switch_options' => [],
                'canonical' => null,
                'alternates' => [],
                'robots' => 'noindex, nofollow',
                'seo_title' => $translation->title,
                'meta_description' => null,
                'is_preview' => true,
            ],
        ]);

        return response($view->render())->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
