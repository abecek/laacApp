<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Content;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicHomeController extends PublicThemeController
{
    /**
     * Render the public homepage shell while Livewire owns the dynamic latest news listing.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'home');
    }
}
