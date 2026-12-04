<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Recruitment\ReadGuildInvitationOptions;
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
 * Both invitation entry points share validation and delegated application actions, including their exception contracts.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class GuildInvitationForm extends Component
{
    #[Locked]
    public ?int $guildId = null;

    #[Locked]
    public bool $modal = false;

    #[Locked]
    public string $targetCharacterName = '';

    #[Locked]
    public bool $showModal = false;

    public string $characterName = '';

    public string $message = '';

    public ?int $inviterCharacterId = null;

    public ?string $statusMessage = null;

    /**
     * Recheck eligibility before opening; changing the browser's button visibility cannot authorize an invitation.
     *
     * @throws HttpException If this is not a profile modal, or no authorized inviter/available target remains.
     * @throws GameDriverOperationException If current source authority cannot be resolved.
     * @throws QueryException If current invitation eligibility cannot be read.
     * @throws InvalidArgumentException If the configured source connection is invalid.
     */
    public function openModal(ReadGuildInvitationOptions $options): void
    {
        $user = auth()->user();
        abort_unless($this->modal && $user instanceof User, 403);
        abort_if($options->forUser($user, $this->guildId, $this->targetCharacterName) === [], 403);
        $this->reset('characterName', 'message', 'inviterCharacterId', 'statusMessage');
        $this->resetValidation();
        $this->showModal = true;
    }

    /** Forget all transient fields so reopening never reuses a previous actor, message or successful submission. */
    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset('characterName', 'message', 'inviterCharacterId', 'statusMessage');
        $this->resetValidation();
    }

    /**
     * Resolve the guild from the explicitly selected owned character; never borrow an alt's source authority.
     *
     * @throws ValidationException If form fields, rate limits or current recruitment rules reject sending.
     * @throws HttpException If the dialog is closed, the actor is unauthenticated or the selection is unauthorized.
     * @throws AuthorizationException If current inviter ownership/source authority has changed.
     * @throws GameDriverOperationException If source authorization cannot be resolved.
     * @throws ModelNotFoundException If the scoped guild disappears before the invitation is recorded.
     * @throws QueryException If eligibility or the atomic invitation/audit cannot be read/saved.
     * @throws JsonEncodingException If the invitation audit cannot be serialized by Eloquent.
     * @throws InvalidArgumentException If request allowance or invitation lifetime is invalid.
     * @throws PDOException If the invitation transaction cannot begin, commit or roll back.
     * @throws Throwable If transaction listeners or source-error reporting extensions propagate a failure.
     */
    public function invite(ManageGuildRecruitment $recruitment, GuildQueries $queries,
        ReadGuildInvitationOptions $options): void
    {
        abort_if($this->modal && (! $this->showModal || $this->statusMessage !== null), 409);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $this->statusMessage = null;
        $this->resetValidation();
        $this->validate(['characterName' => [$this->modal ? 'nullable' : 'required', 'string', 'max:255'],
            'inviterCharacterId' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:2000']], [], [
                'characterName' => __('Character name'), 'inviterCharacterId' => __('Invite as'),
                'message' => __('Message'),
            ]);
        $selection = $options->selected($user, (int) $this->inviterCharacterId, $this->guildId,
            $this->modal ? $this->targetCharacterName : null);
        try {
            $recruitment->invite($user, $queries->guilds()->findOrFail($selection->guildId),
                $this->modal ? $this->targetCharacterName : $this->characterName,
                $this->message, $selection->characterId);
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['message' => __($exception->getMessage())]);
        }
        $this->reset('characterName', 'message', 'inviterCharacterId');
        $this->statusMessage = __('Invitation recorded.');
        $this->dispatch('guild-invitation-sent');
    }

    /**
     * Guests and ineligible accounts see no profile CTA. Source outages hide controls, not the public profile.
     *
     * @throws Throwable If reporting an unavailable-source diagnostic invokes a failing logging listener.
     */
    public function render(ReadGuildInvitationOptions $options): View
    {
        $user = auth()->user();
        $choices = collect();
        if ($user instanceof User) {
            try {
                $choices = collect($options->forUser($user, $this->guildId,
                    $this->modal ? $this->targetCharacterName : null));
            } catch (GameDriverOperationException|PDOException|InvalidArgumentException $exception) {
                report($exception);
            }
        }

        return view('livewire.public.game-guild.guild-invitation-form', ['options' => $choices]);
    }
}
