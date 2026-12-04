<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Recruitment\GuildApplicationCharacters;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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

    /**
     * Open only while the account has a guildless candidate; browser disabling is not an authorization guard.
     *
     * @throws HttpException If there is no authenticated public user or current guild recruitment is closed.
     * @throws AuthorizationException If the account is no longer eligible for guild participation.
     * @throws ModelNotFoundException If the scoped guild is unavailable.
     * @throws QueryException If guilds, ownership or memberships cannot be read.
     * @throws ValidationException If no eligible guildless character remains.
     */
    public function openModal(GuildApplicationCharacters $candidates, GuildQueries $queries,
        GuildConfiguration $configuration): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $characters = $candidates->forUser($actor);
        abort_unless($configuration->enabled('management_enabled')
            && $queries->guilds()->findOrFail($this->guildId)->recruitment_mode === 'open', 403);
        if ($characters->isEmpty()) {
            throw ValidationException::withMessages([
                'characterId' => __('You have no available characters without a guild.'),
            ]);
        }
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
     * @throws HttpException If the dialog is closed or the public guard has no authenticated user.
     * @throws JsonEncodingException If the application audit cannot be serialized by Eloquent.
     * @throws AuthorizationException If verified character ownership or account eligibility changes.
     * @throws ModelNotFoundException If the scoped guild disappears before reading or locking.
     * @throws QueryException If application metadata/audit cannot be saved.
     * @throws InvalidArgumentException If request-rate or invitation-lifetime settings are malformed.
     * @throws PDOException If the application transaction cannot begin, commit or roll back.
     * @throws Throwable If the application action propagates a transaction or error-reporting extension failure.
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

    /**
     * Share one eligibility list between the CTA and modal; never offer characters already in a guild.
     *
     * @throws HttpException If there is no authenticated public user.
     * @throws AuthorizationException If the account no longer qualifies for guild participation.
     * @throws QueryException If current ownership or membership projections cannot be read.
     */
    public function render(GuildApplicationCharacters $candidates): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return view('livewire.public.game-guild.guild-application-form', [
            'characters' => $candidates->forUser($actor),
        ]);
    }
}
