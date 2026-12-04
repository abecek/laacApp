<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\GameCharacter\Images\CharacterImageAccess;
use App\Application\GameCharacter\Images\CharacterImageConfiguration;
use App\Application\GameCharacter\Images\ManageCharacterImages;
use App\Application\GameCharacter\Images\ReadCharacterImages;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Exception-only imports count toward coupling; keep the modal's failure contract explicit.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class CharacterImageForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $characterId = 0;

    #[Locked]
    public string $kind = 'avatar';

    public bool $showModal = false;

    public ?TemporaryUploadedFile $upload = null;

    public ?string $statusMessage = null;

    /**
     * Open only after resolving ownership; never trust an event's character name or account ID.
     *
     * @throws AuthorizationException If the public identity or character cannot be modified.
     * @throws InvalidArgumentException If the image kind or configured upload limits are invalid.
     * @throws QueryException If current ownership cannot be read.
     */
    #[On('edit-character-image')]
    public function open(int $characterId, string $kind, CharacterImageAccess $access,
        CharacterImageConfiguration $configuration): void
    {
        $configuration->policy($kind);
        $access->resolve($this->user(), $characterId);
        $this->reset('upload', 'statusMessage');
        $this->resetValidation();
        $this->characterId = $characterId;
        $this->kind = $kind;
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset('upload', 'statusMessage');
        $this->resetValidation();
    }

    /**
     * Validate before displaying a temporary preview; saving independently decodes/re-encodes pixels.
     *
     * @throws ValidationException If the upload violates the configured format, bytes or dimensions.
     * @throws InvalidArgumentException If upload configuration is invalid.
     */
    public function updatedUpload(CharacterImageConfiguration $configuration): void
    {
        $this->statusMessage = null;
        $policy = $configuration->policy($this->kind);
        $this->validate(['upload' => ['required', 'image', 'mimetypes:'.implode(',', $policy->mimeTypes),
            'max:'.intdiv($policy->maxBytes, 1024),
            'dimensions:min_width='.$policy->minWidth.',min_height='.$policy->minHeight
                .',max_width='.$policy->maxWidth.',max_height='.$policy->maxHeight]]);
    }

    /**
     * Publish pixels only; operational failures are reported and translated into a themed form error.
     *
     * @throws AuthorizationException If ownership or lifecycle no longer permits changes.
     * @throws ValidationException If validation, throttling or storage/publication rejects the upload.
     * @throws InvalidArgumentException If operator configuration is invalid.
     * @throws FilesystemException If a non-runtime storage exception escapes the adapter.
     */
    public function save(ManageCharacterImages $images): void
    {
        $this->validate(['upload' => ['required', 'file']]);
        assert($this->upload instanceof TemporaryUploadedFile);
        try {
            $images->upload($this->user(), $this->characterId, $this->kind, $this->upload);
        } catch (RuntimeException $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'upload' => __('The image could not be saved. Please try again.'),
            ]);
        }
        $this->upload = null;
        $this->statusMessage = __('Image saved.');
        $this->dispatch('character-image-saved')->self();
    }

    /**
     * Retire the current association without exposing private storage paths.
     *
     * @throws AuthorizationException If ownership/lifecycle no longer permits changes.
     * @throws ValidationException If mutation throttling or persistence prevents removal.
     * @throws InvalidArgumentException If the image kind or mutation limit is invalid.
     */
    public function remove(ManageCharacterImages $images): void
    {
        try {
            $images->remove($this->user(), $this->characterId, $this->kind);
        } catch (RuntimeException $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'upload' => __('The image could not be removed. Please try again.'),
            ]);
        }
        $this->upload = null;
        $this->statusMessage = __('Image removed.');
    }

    /**
     * Resolve a fresh private preview only while the modal is open.
     *
     * @throws AuthorizationException If the user lost access while editing.
     * @throws InvalidArgumentException If upload settings are invalid.
     * @throws QueryException If current image/ownership metadata cannot be read.
     */
    public function render(CharacterImageAccess $access, CharacterImageConfiguration $configuration,
        ReadCharacterImages $images): View
    {
        $data = [];
        if ($this->showModal) {
            [$character] = $access->resolve($this->user(), $this->characterId);
            $image = $images->forCharacter($character)->get($this->kind);
            $data = ['characterName' => $character->name, 'policy' => $configuration->policy($this->kind),
                'currentUrl' => $image === null ? null
                    : route('account.character-images.show', ['image' => $image->id])];
        }

        return view('livewire.public.account.character-image-form', $data);
    }

    /** @throws AuthorizationException If the public session is no longer valid. */
    private function user(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
