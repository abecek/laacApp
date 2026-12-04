<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\GameCharacter\Deletion\CharacterDeletionAccess;
use App\Application\GameCharacter\Deletion\CharacterDeletionConfiguration;
use App\Application\GameCharacter\Deletion\RequestCharacterDeletion;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class DeleteCharacterForm extends Component
{
    #[Locked]
    public int $characterId;

    public string $password = '';

    public string $code = '';

    public bool $confirmed = false;

    /**
     * Recheck scope, ownership and status on each render, including requests after a session/link change.
     *
     * @throws AuthorizationException If the session, owner or source link is no longer eligible.
     * @throws GameDriverOperationException If the source driver is unavailable.
     * @throws QueryException If the private ownership projection cannot be read.
     * @throws InvalidArgumentException If deletion settings are invalid.
     */
    public function render(CharacterDeletionAccess $access, CharacterDeletionConfiguration $configuration): View
    {
        [, , $character, $user] = $access->resolve($this->user(), $this->characterId);

        return view('livewire.public.account.delete-character-form', [
            'character' => $character, 'requiresTwoFactor' => $user->hasPublicTwoFactorAuthentication(),
            'delayHours' => $configuration->hours(),
        ]);
    }

    /**
     * Never retain credentials in a rendered snapshot, or claim success before source confirmation.
     *
     * @throws AuthorizationException If the private session or ownership boundary is invalid.
     * @throws ValidationException If confirmation, credentials, source guards or write verification reject the action.
     */
    public function submit(RequestCharacterDeletion $deletions): void
    {
        try {
            if (! $this->confirmed) {
                throw ValidationException::withMessages(['confirmed' => __('Confirm permanent character deletion.')]);
            }
            $request = $deletions->request($this->user(), $this->characterId, $this->password, $this->code);
            if ($request->state === 'failed') {
                throw ValidationException::withMessages(['deletion' => __($request->last_error)]);
            }
            session()->flash('status', $request->state === 'pending' ? __('Character deletion scheduled.')
                : __('Deletion requires source verification. Check My Account or contact support.'));
            $this->redirect(public_route('account.dashboard'));
        } catch (ValidationException|AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'deletion' => __('Deletion could not be confirmed. Check My Account before retrying.'),
            ]);
        } finally {
            $this->password = '';
            $this->code = '';
        }
    }

    /** @throws AuthorizationException If the private session has expired. */
    private function user(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
