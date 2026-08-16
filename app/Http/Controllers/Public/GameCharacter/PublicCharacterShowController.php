<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameCharacter;

use App\Application\GameCharacter\PublicCharacterPresentation;
use App\Application\GameCharacter\ShowPublicCharacter;
use App\Application\Localization\PublicLocalizationViewData;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicCharacterShowController extends PublicThemeController
{
    /** Render one eligible character or the same 404 used for every unavailable source row. */
    public function __invoke(
        string $characterName,
        Request $request,
        ResolveThemeView $themeViews,
        ShowPublicCharacter $showCharacter,
        PublicCharacterPresentation $presentation,
        PublicLocalizationViewData $localizationViewData,
    ): View {
        $character = $showCharacter->find($characterName);
        $publicLocalization = $localizationViewData->forRequest($request, app()->getLocale());
        $publicLocalization['seo_title'] = $character->name;

        return $this->renderThemePage($themeViews, 'characters.show', [
            'character' => $character,
            'sexLabel' => $presentation->sexLabel($character->sexKey),
            'vocationLabel' => $presentation->vocationLabel($character->vocationName),
            'lastLoginLabel' => $presentation->lastLoginLabel($character->lastLoginAt),
            'publicLocalization' => $publicLocalization,
            'backUrl' => $this->backUrl(
                $request,
                public_route('characters.index'),
            ),
        ]);
    }
}
