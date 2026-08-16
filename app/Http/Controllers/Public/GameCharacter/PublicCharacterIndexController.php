<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameCharacter;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicCharacterIndexController extends PublicThemeController
{
    /** Render the themed shell while Livewire owns submitted search state and pagination. */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'characters.index');
    }
}
