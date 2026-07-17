<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Support;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class PublicSupportController extends PublicThemeController
{
    /**
     * Render the public support page entry point while delegating ticket workflows to Livewire and application actions.
     */
    public function __invoke(ResolveThemeView $themeViews): View|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->to(public_route('account.support.index'));
        }

        return $this->renderThemePage($themeViews, 'support.index');
    }
}
