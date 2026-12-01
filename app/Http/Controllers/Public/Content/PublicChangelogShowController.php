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

final class PublicChangelogShowController extends PublicThemeController
{
    /**
     * Render one published changelog entry by slug.
     */
    public function __invoke(
        string $slug,
        Request $request,
        ResolveThemeView $themeViews,
        ShowPublicPost $showPublicPost,
        PublicLocalizedUrlGenerator $localizedUrls,
        PublicLocalizationViewData $localizationViewData,
    ): View|RedirectResponse {
        $post = $showPublicPost->changelog($slug);

        if ($post->slug !== $slug) {
            return new RedirectResponse(
                $localizedUrls->forRoute(
                    'changelog.show',
                    ['slug' => $post->slug],
                    $post->localization->requestedLocale,
                    withPreview: true,
                ),
                301,
            );
        }

        return $this->renderThemePage($themeViews, 'changelog.show', [
            'post' => $post,
            'backUrl' => $this->backUrl($request, public_route('changelog.index')),
            'publicLocalization' => $localizationViewData->forContent($request, $post),
        ]);
    }
}
