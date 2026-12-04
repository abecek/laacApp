<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Avatars\ManageGuildAvatar;
use App\Application\GameGuild\GuildQueries;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Documented propagated exception imports count toward PHPMD coupling without adding runtime dependencies.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GuildAvatarForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $guildId;

    public ?TemporaryUploadedFile $upload = null;

    public ?string $statusMessage = null;

    /**
     * @throws AuthorizationException If current ownership/leadership no longer permits avatar changes.
     * @throws GameDriverOperationException If the source driver cannot initialize for the leadership check.
     * @throws ValidationException If the upload or management rate is invalid.
     * @throws ModelNotFoundException If the scoped guild or staged image disappears before publication.
     * @throws QueryException If publication/audit cannot be persisted.
     * @throws InvalidArgumentException If upload policy or management-rate configuration is malformed.
     * @throws FilesystemException If the private disk throws on the staged image write.
     * @throws RuntimeException If private storage cannot confirm the sanitized write.
     * @throws PDOException If the publication transaction cannot begin, commit or roll back.
     * @throws Throwable If the avatar action propagates a transaction lifecycle failure.
     */
    public function save(ManageGuildAvatar $avatars, GuildQueries $queries): void
    {
        $this->statusMessage = null;
        $this->resetValidation();
        $this->validate(['upload' => ['required', 'image']]);
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $avatars->change($actor, $queries->guilds()->findOrFail($this->guildId), $this->upload);
        $this->upload = null;
        $this->statusMessage = __('Image saved.');
    }

    /**
     * @throws AuthorizationException If current source leadership no longer permits removal.
     * @throws GameDriverOperationException If the source driver cannot initialize for the leadership check.
     * @throws ValidationException If the management rate is exceeded.
     * @throws ModelNotFoundException If the scoped guild disappears before locking.
     * @throws QueryException If detachment/audit cannot be persisted.
     * @throws InvalidArgumentException If the configured management allowance is malformed.
     * @throws PDOException If the detachment transaction cannot begin, commit or roll back.
     * @throws Throwable If the avatar action propagates a transaction lifecycle failure.
     */
    public function remove(ManageGuildAvatar $avatars, GuildQueries $queries): void
    {
        $this->statusMessage = null;
        $this->resetValidation();
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $avatars->change($actor, $queries->guilds()->findOrFail($this->guildId), null);
        $this->upload = null;
        $this->statusMessage = __('Image removed.');
    }

    public function render(ManageGuildAvatar $avatars, GuildQueries $queries): View
    {
        $guild = $queries->guilds()->findOrFail($this->guildId);

        return view('livewire.public.game-guild.guild-avatar-form', ['policy' => $avatars->policy(),
            'preview' => $guild->avatar_path === null ? null : public_route('guilds.avatar',
                ['image' => pathinfo($guild->avatar_path, PATHINFO_FILENAME)])]);
    }
}
