<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicRegisterController extends PublicThemeController
{
    /**
     * Render the public registration shell while Livewire owns form submission state.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'auth.register');
    }
}
