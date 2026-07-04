<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicAgreementPreferenceController extends PublicThemeController
{
    /**
     * Render the authenticated user's agreement review and optional preference management page.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'account.agreement-preferences');
    }
}
