<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicAccountAgreementController extends PublicThemeController
{
    /**
     * Render required agreement versions that must be accepted before account access continues.
     */
    public function __invoke(
        ResolveThemeView $themeViews,
    ): View {
        return $this->renderThemePage($themeViews, 'account.agreements.index');
    }
}
