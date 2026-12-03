<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicLoginController extends PublicThemeController
{
    /**
     * Render the public login shell while Livewire owns credential submission.
     */
    public function __invoke(ResolveThemeView $themeViews, Request $request): View
    {
        if ($request->hasHeader('X-Livewire')) {
            // Livewire follows the redirect before navigating the browser to the same URL.
            $request->session()->keep('error');
        }

        return $this->renderThemePage($themeViews, 'auth.login');
    }
}
