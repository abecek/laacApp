<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\Content\ShowPublicPost;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicChangelogShowController extends PublicThemeController
{
    /**
     * Render one published changelog entry by slug.
     */
    public function __invoke(string $slug, ResolveThemeView $themeViews, ShowPublicPost $showPublicPost): View
    {
        return $this->renderThemePage($themeViews, 'changelog.show', [
            'post' => $showPublicPost->changelog($slug),
        ]);
    }
}
