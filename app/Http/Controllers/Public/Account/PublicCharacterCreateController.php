<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\GameCharacter\Creation\CharacterCreationAccess;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicCharacterCreateController extends PublicThemeController
{
    public function __invoke(Request $request, ResolveThemeView $themes, CharacterCreationAccess $access): View
    {
        $user = $request->user();
        assert($user instanceof User);
        $access->resolve($user);

        return $this->renderThemePage($themes, 'account.characters.create');
    }
}
