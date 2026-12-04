<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Application\GameCharacter\Naming\CharacterNameConfiguration;
use App\Application\Theme\ResolveThemeView;
use App\Domain\GameBridge\GameBridgeException;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\GameDriver\CharacterAccessHold;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class PublicCharacterRenameController extends PublicThemeController
{
    /** Show only the authenticated owner's unresolved name strikes. */
    public function show(
        Request $request,
        ResolveThemeView $themes,
        CharacterAccessHolds $holds,
        CharacterNameConfiguration $names,
    ): View|Response {
        $owner = $request->user();
        abort_unless($owner instanceof User, 403);
        if ($holds->getWebRestriction($owner) !== 'name_strike') {
            return response()->view('errors.403', [
                'description' => __('None of your characters currently requires a name change.'),
            ], Response::HTTP_FORBIDDEN);
        }
        $strikes = CharacterAccessHold::query()->where('user_id', $owner->id)->where('reason', 'name_strike')
            ->where('active', true)->with('character')->get();

        return $this->renderThemePage($themes, 'account.character-rename', [
            'strikes' => $strikes,
            'nameConstraints' => $names->constraints(),
        ]);
    }

    /**
     * The hold ID is checked against the authenticated user at execution.
     *
     * @SuppressWarnings("PHPMD.StaticAccess") Laravel validation exception factory.
     */
    public function store(Request $request, string $hold, CharacterAccessHolds $holds): RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner instanceof User, 403);
        $input = $request->validate(['name' => ['required', 'string']]);
        try {
            $command = $holds->rename($owner, $hold, (string) $input['name']);
        } catch (GameBridgeException $exception) {
            throw ValidationException::withMessages(['name' => $exception->getMessage()]);
        }
        if ($command->state === 'rejected') {
            throw ValidationException::withMessages(['name' => __('The game declined the rename. Log out and retry.')]);
        }

        return redirect()->to(public_route('account.dashboard'));
    }
}
