<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicAccountSupportIndexController extends PublicThemeController
{
    /**
     * Render the authenticated user's support ticket list page.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'account.support.index');
    }
}
