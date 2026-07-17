<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Content;

use App\Application\Content\ShowPublicPost;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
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
    ): View {
        return $this->renderThemePage($themeViews, 'changelog.show', [
            'post' => $showPublicPost->changelog($slug),
            'backUrl' => $this->backUrl($request, public_route('changelog.index')),
        ]);
    }
}
