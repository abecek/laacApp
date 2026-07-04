<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Content;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicNewsIndexController extends PublicThemeController
{
    /**
     * Render the public news archive shell while Livewire owns pagination inside the listing.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'news.index');
    }
}
