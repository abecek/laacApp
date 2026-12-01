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

final class PublicNewsShowController extends PublicThemeController
{
    /**
     * Render one published news post by slug.
     */
    public function __invoke(
        string $slug,
        Request $request,
        ResolveThemeView $themeViews,
        ShowPublicPost $showPublicPost,
        PublicLocalizedUrlGenerator $localizedUrls,
        PublicLocalizationViewData $localizationViewData,
    ): View|RedirectResponse {
        $post = $showPublicPost->news($slug);

        if ($post->slug !== $slug) {
            return new RedirectResponse(
                $localizedUrls->forRoute(
                    'news.show',
                    ['slug' => $post->slug],
                    $post->localization->requestedLocale,
                    withPreview: true,
                ),
                301,
            );
        }

        return $this->renderThemePage($themeViews, 'news.show', [
            'post' => $post,
            'backUrl' => $this->backUrl($request, public_route('news.index')),
            'publicLocalization' => $localizationViewData->forContent($request, $post),
        ]);
    }
}
