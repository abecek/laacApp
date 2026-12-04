<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Recruitment\GuildRecruitmentActors;
use App\Application\GameGuild\Recruitment\RequestGuildAdmission;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildRecruitmentAction;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class GuildAdmissionForm extends Component
{
    #[Locked]
    public int $guildId;

    #[Locked]
    public ?int $requestId = null;

    public ?int $characterId = null;

    public ?string $statusMessage = null;

    /**
     * @throws AuthorizationException If the account is no longer eligible for guild management.
     * @throws HttpException If the request is expired or no authenticated, authorized officer can open the form.
     * @throws ModelNotFoundException If the pending application or guild is unavailable.
     * @throws GameDriverOperationException If the source profile cannot initialize.
     * @throws QueryException If current officer choices cannot be read.
     */
    #[On('open-guild-admission')]
    public function open(int $requestId, GuildQueries $queries, GuildRecruitmentActors $actors): void
    {
        $request = GuildRecruitmentRequest::query()->where('guild_id', $this->guildId)
            ->where('kind', 'application')->where('state', 'pending')->findOrFail($requestId);
        abort_unless($request->expires_at !== null && $request->expires_at->isFuture(), 409);
        $guild = $queries->guilds()->findOrFail($this->guildId);
        abort_if($actors->choices($this->actor(), $guild, GuildRecruitmentAction::Cancel)->isEmpty(), 403);
        $this->reset('characterId', 'statusMessage');
        $this->resetValidation();
        $this->requestId = $request->id;
    }

    /** Reset transient selections so opening a new request never reuses a previously chosen officer. */
    public function close(): void
    {
        $this->reset('requestId', 'characterId', 'statusMessage');
        $this->resetValidation();
    }

    /**
     * @throws ValidationException If selection, bridge availability or grant state rejects admission.
     * @throws AuthorizationException If the selected officer or applicant no longer qualifies.
     * @throws ModelNotFoundException If the guild, applicant or request is unavailable.
     * @throws MultipleRecordsFoundException If the target projection is ambiguous.
     * @throws GameDriverOperationException If the source profile cannot initialize.
     * @throws InvalidArgumentException If the configured admission limits are malformed.
     * @throws JsonException If the immutable command cannot be serialized.
     * @throws JsonEncodingException If the admission audit payload cannot be serialized by Eloquent.
     * @throws HttpException If no application was selected or no public account is authenticated.
     * @throws QueryException If intent/audit persistence fails.
     * @throws PDOException If the intent transaction cannot begin, commit or roll back.
     * @throws Throwable If an intent transaction lifecycle listener propagates another failure.
     */
    public function submit(RequestGuildAdmission $admission): void
    {
        abort_if($this->requestId === null, 409);
        $this->validate(['characterId' => ['required', 'integer', 'min:1']], [], ['characterId' => __('Character')]);
        $request = GuildRecruitmentRequest::query()->where('guild_id', $this->guildId)
            ->where('kind', 'application')->findOrFail($this->requestId);
        try {
            $admission->request($this->actor(), $request, $this->characterId);
        } catch (GameBridgeException|GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['characterId' => __($exception->getMessage())]);
        }
        $this->statusMessage = __(config('game-guilds.write_backend') === 'bridge'
            ? 'Guild admission requested. Waiting for game confirmation.'
            : 'Guild admission requested. Keep the character logged out until confirmation.');
        $this->dispatch('guild-admission-requested');
    }

    /**
     * @throws AuthorizationException If the actor/source no longer permits guild management.
     * @throws HttpException If there is no authenticated public account when resolving officer choices.
     * @throws ModelNotFoundException If the scoped guild is unavailable.
     * @throws GameDriverOperationException If the source profile cannot initialize.
     * @throws QueryException If officer choices cannot be read.
     */
    public function render(GuildQueries $queries, GuildRecruitmentActors $actors): View
    {
        return view('livewire.public.game-guild.guild-admission-form', [
            'characters' => $this->requestId === null ? [] : $actors->choices($this->actor(),
                $queries->guilds()->findOrFail($this->guildId), GuildRecruitmentAction::Cancel),
        ]);
    }

    /**
     * Resolve the current guard identity, never a submitted account identifier.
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
