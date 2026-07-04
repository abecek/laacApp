<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Server;

use App\Application\Consent\RequiredAgreementResolver;
use App\Application\Theme\ResolveThemeView;
use App\Domain\Consent\AgreementKey;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicServerRulesController extends PublicThemeController
{
    /**
     * Render the latest published Server Rules agreement version as the public rules page.
     */
    public function __invoke(
        ResolveThemeView $themeViews,
        RequiredAgreementResolver $agreementResolver,
    ): View {
        return $this->renderThemePage($themeViews, 'server.rules', [
            'serverRulesAgreement' => $agreementResolver->currentVersionForKey(AgreementKey::SERVER_RULES),
        ]);
    }
}
