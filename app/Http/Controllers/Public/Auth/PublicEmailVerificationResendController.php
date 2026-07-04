<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Auth;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicEmailVerificationResendController extends PublicThemeController
{
    /**
     * Render the neutral resend verification page.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'auth.resend-verification');
    }
}
