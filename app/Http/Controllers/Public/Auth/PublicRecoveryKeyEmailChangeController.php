<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicRecoveryKeyEmailChangeController extends PublicThemeController
{
    /**
     * Render the public recovery-key email change form.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'auth.recovery-key-email-change');
    }
}
