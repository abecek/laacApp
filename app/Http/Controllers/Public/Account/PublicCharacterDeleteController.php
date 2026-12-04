<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\GameCharacter\Deletion\CharacterDeletionAccess;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicCharacterDeleteController extends PublicThemeController
{
    /** Authorize the private local ID before rendering any character information. */
    public function __invoke(Request $request, int $characterId, ResolveThemeView $themes,
        CharacterDeletionAccess $access): View
    {
        $user = $request->user();
        assert($user instanceof User);
        $access->resolve($user, $characterId);

        return $this->renderThemePage($themes, 'account.characters.delete', ['characterId' => $characterId]);
    }
}
