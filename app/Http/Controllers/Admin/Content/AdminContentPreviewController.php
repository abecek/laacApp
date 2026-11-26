<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ContentEntryPreviewFactory;
use App\Application\Downloads\DownloadsPage;
use App\Application\Localization\PublicLocaleRegistry;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Content\ContentType;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\Content\ContentEntry;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class AdminContentPreviewController extends PublicThemeController
{
    public function __invoke(
        ContentEntry $entry,
        string $locale,
        AdminPermissionChecker $permissions,
        PublicLocaleRegistry $locales,
        ContentEntryPreviewFactory $previews,
        ResolveThemeView $themeViews,
        DownloadsPage $downloads,
    ): Response {
        $permission = $entry->type === ContentType::Page
            ? AdminPermissionKey::ContentPagesView
            : AdminPermissionKey::ContentView;
        abort_unless($permissions->currentCan($permission), 403);

        try {
            $post = $previews->make($entry, $locale);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        app()->setLocale($locale);
        $previewLocales = [];

        foreach (array_keys($post->localization->availableSlugs) as $availableLocale) {
            $previewLocales[$availableLocale] = [
                'label' => $locales->get($availableLocale)['name'],
                'url' => URL::temporarySignedRoute(
                    'admin.content.preview',
                    now()->addMinutes(10),
                    ['entry' => $entry->getKey(), 'locale' => $availableLocale],
                ),
            ];
        }

        $view = $this->renderThemePage($themeViews, 'content.preview', [
            'post' => $post,
            'downloadsLayout' => $downloads->getLayout($entry, $post),
            'previewLocales' => $previewLocales,
            'activePreviewLocale' => $locale,
            'publicLocalization' => [
                'active' => [...$locales->get($locale), 'code' => $locale],
                'switch_options' => [],
                'canonical' => null,
                'alternates' => [],
                'robots' => 'noindex, nofollow',
                'seo_title' => $post->localization->seo->title ?: $post->title,
                'meta_description' => $post->localization->seo->description ?: $post->excerpt,
                'is_preview' => true,
            ],
        ]);

        return response($view->render())
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
