<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicAccountPasswordController extends PublicThemeController
{
    /**
     * Render the authenticated password change request form.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'account.password.edit');
    }
}
