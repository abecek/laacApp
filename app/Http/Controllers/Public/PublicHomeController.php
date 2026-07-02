<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\ListPublicPosts;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicHomeController extends PublicThemeController
{
    /**
     * Render the public homepage with the latest published news listing.
     */
    public function __invoke(
        ResolveThemeView $themeViews,
        ListPublicPosts $listPublicPosts,
        ContentPublicConfiguration $contentConfig,
    ): View {
        return $this->renderThemePage($themeViews, 'home', [
            'latestNewsPosts' => $listPublicPosts->publishedNews($contentConfig->homepageNewsLimit()),
        ]);
    }
}
