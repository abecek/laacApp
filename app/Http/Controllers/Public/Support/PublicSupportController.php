<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Support;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicSupportController extends PublicThemeController
{
    /**
     * Render the public Support placeholder without creating ticket or moderation workflows yet.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'support.index');
    }
}
