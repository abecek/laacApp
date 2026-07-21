<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Content;

use App\Application\Content\ShowPublicPost;
use App\Application\Localization\PublicLocalizationViewData;
use App\Application\Localization\PublicLocalizedUrlGenerator;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PublicCmsPageController extends PublicThemeController
{
    /** Render a localized published CMS Page or redirect a fallback slug to its canonical translation. */
    public function __invoke(
        string $slug,
        Request $request,
        ResolveThemeView $themeViews,
        ShowPublicPost $pages,
        PublicLocalizedUrlGenerator $urls,
        PublicLocalizationViewData $localization
    ): View|RedirectResponse {
        $page = $pages->page($slug);
        if ($page->slug !== $slug) {
            return new RedirectResponse(
                $urls->forRoute(
                    'pages.show',
                    ['slug' => $page->slug],
                    $page->localization->requestedLocale),
                301
            );
        }

        return $this->renderThemePage(
            $themeViews,
            'pages.show',
            [
                'page' => $page,
                'publicLocalization' => $localization->forContent($request, $page),
            ]
        );
    }
}
