<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\GuildRecruitmentActors;
use App\Application\GameGuild\ListGuildRecruitmentRequests;
use App\Application\GameGuild\ManageGuildRecruitment;
use App\Application\GameGuild\ReadRecruitmentCharacters;
use App\Application\GameGuild\VerifyGuildOfficer;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildRecruitmentAction;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Delegated UI actions document propagated exception types, which also count toward PHPMD's coupling metric.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GuildRecruitment extends Component
{
    use WithPagination;

    #[Locked]
    public int $guildId;

    public string $characterName = '';

    public string $message = '';

    public ?int $inviterCharacterId = null;

    public ?int $cancelCharacterId = null;

    #[Locked]
    public ?int $cancelRequestId = null;

    public ?string $statusMessage = null;

    #[Locked]
    public ?int $feedbackRequestId = null;

    #[Url(as: 'q')]
    public string $requestQuery = '';

    #[Url(as: 'state')]
    public string $requestState = '';

    #[Url(as: 'kind')]
    public string $requestKind = '';

    #[Url(as: 'sort')]
    public string $requestSort = 'newest';

    #[Url(as: 'per_page')]
    public int $perPage = 25;

    protected $listeners = ['guild-admission-requested' => '$refresh'];

    /**
     * Require current source membership before displaying private recruitment records.
     *
     * @throws HttpException If the public account is unauthenticated or has no permitted guild role.
     * @throws AuthorizationException If the actor/source no longer permits guild management.
     * @throws ModelNotFoundException If the guild is absent from the active source scope.
     * @throws QueryException If current source membership cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the role check.
     */
    public function mount(GuildQueries $queries, VerifyGuildOfficer $officers): void
    {
        $guild = $queries->guilds()->findOrFail($this->guildId);
        abort_unless(in_array($officers->role($this->actor(), $guild), ['leader', 'vice_leader', 'member'], true), 403);
    }

    /**
     * Apply the bounded form explicitly, avoiding a source authorization read for each search keystroke.
     *
     * @throws ValidationException If a filter, sort option or page size is invalid.
     */
    public function filterRequests(): void
    {
        $this->validate([
            'requestQuery' => ['string', 'max:64'],
            'requestState' => ['nullable', 'in:'.implode(',', ListGuildRecruitmentRequests::STATES)],
            'requestKind' => ['nullable', 'in:'.implode(',', ListGuildRecruitmentRequests::KINDS)],
            'requestSort' => ['in:'.implode(',', ListGuildRecruitmentRequests::SORTS)],
            'perPage' => ['integer', 'in:'.implode(',', ListGuildRecruitmentRequests::PAGE_SIZES)],
        ]);
        $this->resetPage();
        $this->statusMessage = null;
        $this->feedbackRequestId = null;
    }

    /** Clear only listing controls, preserving any unsent invitation fields. */
    public function resetFilters(): void
    {
        $this->reset('requestQuery', 'requestState', 'requestKind', 'requestSort', 'perPage');
        $this->resetPage();
        $this->resetValidation();
    }

    /** Keep each changed listing control on its first page, including Livewire updates outside form submission. */
    public function updated(string $property): void
    {
        if (in_array($property, ['requestQuery', 'requestState', 'requestKind', 'requestSort', 'perPage'], true)) {
            $this->resetPage();
            $this->statusMessage = null;
            $this->feedbackRequestId = null;
        }
    }

    /**
     * @throws ValidationException If invitation input or current recruitment rules reject this request.
     * @throws HttpException If there is no authenticated public account.
     * @throws JsonEncodingException If the invitation audit cannot be serialized by Eloquent.
     * @throws AuthorizationException If the selected inviter no longer has current source authority.
     * @throws GameDriverOperationException If the source driver cannot initialize for the sender-role check.
     * @throws ModelNotFoundException If the guild no longer exists in the active scope.
     * @throws QueryException If current authority or the atomic invitation/audit cannot be saved.
     * @throws InvalidArgumentException If request-rate or invitation-lifetime settings are malformed.
     * @throws PDOException If the invitation transaction cannot begin, commit or roll back.
     * @throws Throwable If the invitation action propagates a transaction lifecycle failure.
     */
    public function invite(ManageGuildRecruitment $recruitment, GuildQueries $queries): void
    {
        $this->feedbackRequestId = null;
        $this->statusMessage = null;
        $this->resetValidation();
        $this->validate(['characterName' => ['required', 'string', 'max:255'],
            'inviterCharacterId' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:2000']], [], [
                'characterName' => __('Character name'), 'inviterCharacterId' => __('Invite as'),
                'message' => __('Message'),
            ]);
        try {
            $recruitment->invite($this->actor(), $queries->guilds()->findOrFail($this->guildId),
                $this->characterName, $this->message, (int) $this->inviterCharacterId);
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['message' => __($exception->getMessage())]);
        }
        $this->reset('characterName', 'message', 'inviterCharacterId');
        $this->statusMessage = __('Invitation recorded.');
    }

    /**
     * @throws ValidationException If the scoped request can no longer undergo the selected transition.
     * @throws HttpException If there is no authenticated public account.
     * @throws JsonEncodingException If the decision audit cannot be serialized by Eloquent.
     * @throws AuthorizationException If current source authority no longer permits the transition.
     * @throws GameDriverOperationException If the source driver cannot initialize for an officer-role check.
     * @throws ModelNotFoundException If the request is absent or belongs to another guild.
     * @throws QueryException If source authorization or the local transition/audit fails.
     * @throws InvalidArgumentException If the configured request allowance is malformed.
     * @throws PDOException If the decision transaction cannot begin, commit or roll back.
     * @throws Throwable If the decision action propagates a transaction lifecycle failure.
     */
    public function decide(int $requestId, string $decision, ManageGuildRecruitment $recruitment): void
    {
        $this->feedbackRequestId = $requestId;
        $this->statusMessage = null;
        $this->resetValidation();
        $request = GuildRecruitmentRequest::query()->where('guild_id', $this->guildId)->findOrFail($requestId);
        try {
            $recruitment->decide($this->actor(), $request, $decision);
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['message' => __($exception->getMessage())]);
        }
        $this->statusMessage = __('Recruitment request updated.');
    }

    /**
     * Open a scoped invitation dialog only when this account has a currently authorized cancelling character.
     *
     * @throws HttpException If the invitation is not actionable or the current public actor is not authorized.
     * @throws AuthorizationException If the account/source no longer allows guild management.
     * @throws GameDriverOperationException If the source driver cannot initialize for the cancelling-role check.
     * @throws ModelNotFoundException If the guild or its scoped invitation no longer exists.
     * @throws QueryException If current ownership or source authority cannot be read.
     */
    public function openCancellation(int $requestId, GuildQueries $queries, GuildRecruitmentActors $actors): void
    {
        $guild = $queries->guilds()->findOrFail($this->guildId);
        $request = GuildRecruitmentRequest::query()->where('guild_id', $guild->id)->findOrFail($requestId);
        abort_unless($request->kind === 'invitation'
            && in_array($request->state, ['pending', 'officer_review'], true)
            && ($request->expires_at === null || $request->expires_at->isFuture()), 409);
        abort_if($actors->choices($this->actor(), $guild, GuildRecruitmentAction::Cancel)->isEmpty(), 403);
        $this->resetValidation();
        $this->cancelCharacterId = null;
        $this->statusMessage = null;
        $this->cancelRequestId = $requestId;
    }

    /** Clear selection so reopening another invitation cannot accidentally reuse the previous actor. */
    public function closeCancellation(): void
    {
        $this->reset('cancelRequestId', 'cancelCharacterId');
        $this->resetValidation();
    }

    /**
     * @throws ValidationException If no character was selected or the invitation can no longer be cancelled.
     * @throws HttpException If no invitation was selected or no public account is authenticated.
     * @throws JsonEncodingException If the cancellation audit cannot be serialized by Eloquent.
     * @throws AuthorizationException If the selected character is no longer owned or individually authorized.
     * @throws GameDriverOperationException If the source driver cannot initialize for the cancelling-role check.
     * @throws ModelNotFoundException If the invitation no longer exists in this guild.
     * @throws QueryException If current authority or the cancellation/audit fails.
     * @throws InvalidArgumentException If the configured request allowance is malformed.
     * @throws PDOException If the cancellation transaction cannot begin, commit or roll back.
     * @throws Throwable If the cancellation action propagates a transaction lifecycle failure.
     */
    public function cancelInvitation(ManageGuildRecruitment $recruitment): void
    {
        abort_if($this->cancelRequestId === null, 409);
        $this->validate(['cancelCharacterId' => ['required', 'integer', 'min:1']], [], [
            'cancelCharacterId' => __('Cancel as'),
        ]);
        $request = GuildRecruitmentRequest::query()->where('guild_id', $this->guildId)
            ->findOrFail($this->cancelRequestId);
        try {
            $recruitment->decide($this->actor(), $request, 'cancel_invitation', $this->cancelCharacterId);
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['cancelCharacterId' => __($exception->getMessage())]);
        }
        $this->feedbackRequestId = $request->id;
        $this->closeCancellation();
        $this->statusMessage = __('Recruitment request updated.');
    }

    /**
     * Recheck source authority on every render and restrict ordinary members to their own invitation proposals.
     *
     * @throws HttpException If there is no authenticated public account.
     * @throws AuthorizationException If the actor/source no longer permits guild management.
     * @throws ModelNotFoundException If the guild is absent from the active source scope.
     * @throws QueryException If current source roles or the local recruitment page cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the role check.
     */
    public function render(GuildQueries $queries, ListGuildRecruitmentRequests $listing,
        ReadRecruitmentCharacters $names, GuildRecruitmentActors $actors): View
    {
        $guild = $queries->guilds()->findOrFail($this->guildId);
        $actor = $this->actor();
        $result = $listing->page($actor, $guild, ['query' => $this->requestQuery, 'state' => $this->requestState,
            'kind' => $this->requestKind, 'sort' => $this->requestSort, 'perPage' => $this->perPage], $this->getPage());
        $role = $result['role'];
        $page = $result['requests'];

        return view('livewire.public.game-guild.guild-recruitment', ['guild' => $guild, 'role' => $role,
            'invitingCharacters' => $actors->choices($actor, $guild),
            'cancellingCharacters' => $this->cancelRequestId === null ? []
                : $actors->choices($actor, $guild, GuildRecruitmentAction::Cancel),
            'requests' => $page, 'characters' => $names->forIds($page->getCollection()->pluck('character_id')->all())]);
    }

    /**
     * Resolve a fresh public guard identity rather than accepting an actor ID from component state.
     *
     * @throws HttpException If the public guard has no authenticated user.
     */
    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
