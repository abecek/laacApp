<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\ManageGuildRecruitment;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use Throwable;

/**
 * Documented propagated exception imports count toward PHPMD coupling without adding runtime dependencies.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GuildApplicationForm extends Component
{
    #[Locked]
    public int $guildId;

    public ?int $characterId = null;

    public string $message = '';

    public ?string $statusMessage = null;

    #[Locked]
    public bool $showModal = false;

    /** Open a clean dialog only while current portal eligibility and guild recruitment allow applications. */
    public function openModal(GuildActorAccess $access, GuildQueries $queries, GuildConfiguration $configuration): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $access->user($actor);
        abort_unless($configuration->enabled('management_enabled')
            && $queries->guilds()->findOrFail($this->guildId)->recruitment_mode === 'open', 403);
        $this->reset('characterId', 'message', 'statusMessage');
        $this->resetValidation();
        $this->showModal = true;
    }

    /** Clear transient form data on dismissal; native dialog restores focus to the CTA. */
    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset('characterId', 'message', 'statusMessage');
        $this->resetValidation();
    }

    /**
     * @throws ValidationException If application fields or recruitment policy reject submission.
     * @throws AuthorizationException If verified character ownership or account eligibility changes.
     * @throws ModelNotFoundException If the scoped guild disappears before reading or locking.
     * @throws QueryException If application metadata/audit cannot be saved.
     * @throws InvalidArgumentException If request-rate or invitation-lifetime settings are malformed.
     * @throws PDOException If the application transaction cannot begin, commit or roll back.
     * @throws Throwable If the application action propagates a transaction lifecycle failure.
     */
    public function submit(ManageGuildRecruitment $recruitment, GuildQueries $queries): void
    {
        abort_unless($this->showModal, 409);
        $this->statusMessage = null;
        $this->resetValidation();
        $this->validate(['characterId' => ['required', 'integer'], 'message' => ['nullable', 'string', 'max:2000']]);
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            $recruitment->apply($actor, $queries->guilds()->findOrFail($this->guildId),
                $this->characterId, $this->message);
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['message' => __($exception->getMessage())]);
        }
        $this->statusMessage = __('Your application has been submitted.');
        $this->message = '';
    }

    public function render(GuildActorAccess $access): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $access->user($actor);

        return view('livewire.public.game-guild.guild-application-form', [
            'characters' => $this->showModal ? $access->characters($actor) : [],
        ]);
    }
}
