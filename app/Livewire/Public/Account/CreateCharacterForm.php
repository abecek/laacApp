<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\GameCharacter\Creation\CharacterCreationAccess;
use App\Application\GameCharacter\Creation\CreateAccountCharacter;
use App\Application\GameCharacter\Naming\CharacterNameConfiguration;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class CreateCharacterForm extends Component
{
    public string $name = '';

    public ?int $sex = null;

    public string $template = '';

    #[Locked]
    public string $requestKey;

    public ?string $statusMessage = null;

    public function mount(CharacterCreationAccess $access): void
    {
        $this->requestKey = (string) Str::uuid();
        $user = $this->currentUser();
        [$driver] = $access->resolve($user);
        try {
            $choices = $driver->characterTemplates();
            if (count($choices) === 1) {
                $this->template = (string) array_key_first($choices);
            }
        } catch (Throwable) {
            // Rendering shows the bounded unavailable message without exposing a private path or raw parser error.
        }
    }

    /**
     * Render fresh starter choices and the same name constraints enforced by creation.
     *
     * @throws AuthorizationException If the current user/link is no longer eligible.
     * @throws GameDriverOperationException If the configured driver cannot be resolved.
     * @throws InvalidArgumentException If operator-controlled name limits are invalid.
     */
    public function render(CharacterCreationAccess $access, CharacterNameConfiguration $names): View
    {
        $user = $this->currentUser();
        [$driver] = $access->resolve($user);
        try {
            $templates = $driver->characterTemplates();
        } catch (Throwable) {
            $templates = [];
        }

        $hasSelectedSex = in_array($this->sex, [0, 1], true);
        $selectedTemplate = $hasSelectedSex ? ($templates[$this->template] ?? null) : null;

        return view('livewire.public.account.create-character-form', [
            'templates' => $templates,
            'hasSelectedSex' => $hasSelectedSex,
            'selectedTemplate' => $selectedTemplate,
            'selectedTemplateImage' => $this->sex === null ? null : $selectedTemplate?->imageForSex($this->sex),
            'nameConstraints' => $names->constraints(),
        ]);
    }

    public function submit(CreateAccountCharacter $creation): void
    {
        $user = $this->currentUser();
        $this->resetErrorBag();
        try {
            $published = $creation->create($user, $this->requestKey, $this->name, $this->sex, $this->template);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['creation_rejected'])) {
                $this->requestKey = (string) Str::uuid();
            }

            throw $exception;
        }
        if ($published) {
            session()->flash('status', __('Character created successfully.'));
            $this->redirect(public_route('account.dashboard'));

            return;
        }
        $this->statusMessage = __('Your character exists in the game. Local synchronization is pending. '
            .'Submit again to retry synchronization without creating another character.');
    }

    /** @throws AuthorizationException If a stale Livewire form is replayed after logout. */
    private function currentUser(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
