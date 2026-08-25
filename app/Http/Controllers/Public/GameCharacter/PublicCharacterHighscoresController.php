<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameCharacter;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicCharacterHighscoresController extends PublicThemeController
{
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'characters.highscores');
    }
}
