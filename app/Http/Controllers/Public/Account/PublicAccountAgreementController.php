<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Consent\RequiredAgreementResolver;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicAccountAgreementController extends PublicThemeController
{
    /**
     * Render required agreement versions that must be accepted before account access continues.
     */
    public function __invoke(
        Request $request,
        ResolveThemeView $themeViews,
        RequiredAgreementResolver $agreementResolver,
    ): View {
        /** @var User $user */
        $user = $request->user();

        return $this->renderThemePage($themeViews, 'account.agreements.index', [
            'missingAgreements' => $agreementResolver->missingForUser($user),
        ]);
    }
}
