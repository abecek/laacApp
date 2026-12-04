<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Creation\GuildCreationAvailability;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Recruitment\ListAccountGuildRecruitment;
use App\Application\GameGuild\Recruitment\ManageGuildRecruitment;
use App\Application\GameGuild\Recruitment\ReadRecruitmentCharacters;
use App\Application\GameGuild\Recruitment\RequestGuildAdmission;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GameGuildInvite;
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
use Livewire\Component;
use Livewire\WithPagination;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Documented propagated exception imports count toward PHPMD coupling without adding runtime dependencies.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class AccountGuilds extends Component
{
    use WithPagination;

    public ?string $statusMessage = null;

    #[Locked]
    public ?int $feedbackRequestId = null;

    /**
     * @throws AuthorizationException If the invited character no longer belongs to this eligible account.
     * @throws ModelNotFoundException If the request disappeared.
     * @throws ValidationException If the grant or bridge preflight rejects the request.
     * @throws MultipleRecordsFoundException If the target projection is ambiguous.
     * @throws GameDriverOperationException If the source profile cannot initialize.
     * @throws InvalidArgumentException If the configured admission bounds are malformed.
     * @throws JsonException If the immutable command cannot be serialized.
     * @throws JsonEncodingException If the admission audit payload cannot be serialized by Eloquent.
     * @throws HttpException If there is no authenticated public account.
     * @throws QueryException If local intent/audit persistence fails.
     * @throws PDOException If the local intent transaction cannot begin, commit or roll back.
     * @throws Throwable If an intent transaction lifecycle listener propagates another failure.
     */
    public function accept(int $requestId, RequestGuildAdmission $admission): void
    {
        $this->statusMessage = null;
        $this->resetValidation();
        $this->feedbackRequestId = $requestId;
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $request = GuildRecruitmentRequest::query()->where('kind', 'invitation')->findOrFail($requestId);
        try {
            $admission->request($actor, $request);
        } catch (GameBridgeException|GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['request' => __($exception->getMessage())]);
        }
        $this->statusMessage = __(config('game-guilds.write_backend') === 'bridge'
            ? 'Guild admission requested. Waiting for game confirmation.'
            : 'Guild admission requested. Keep the character logged out until confirmation.');
    }

    /**
     * @throws ValidationException If the request is no longer pending or the request rate is exceeded.
     * @throws HttpException If there is no authenticated public account.
     * @throws AuthorizationException If the invited character is no longer owned by an eligible account.
     * @throws ModelNotFoundException If the request or guild disappears before reading or locking.
     * @throws QueryException If cancellation and its audit cannot be persisted.
     * @throws JsonEncodingException If the cancellation audit cannot be serialized by Eloquent.
     * @throws InvalidArgumentException If the configured request allowance is malformed.
     * @throws PDOException If the cancellation transaction cannot begin, commit or roll back.
     * @throws Throwable If the cancellation action propagates a transaction lifecycle failure.
     */
    public function cancel(int $requestId, ManageGuildRecruitment $recruitment): void
    {
        $this->statusMessage = null;
        $this->resetValidation();
        $this->feedbackRequestId = $requestId;
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            $recruitment->decide($actor, GuildRecruitmentRequest::query()->findOrFail($requestId), 'cancel');
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['request' => __($exception->getMessage())]);
        }
    }

    /**
     * Read only the current account's scoped guilds and recruitment history.
     *
     * @throws HttpException If there is no authenticated public account.
     * @throws AuthorizationException If current account eligibility no longer permits guild participation.
     * @throws QueryException If ownership, memberships, invitations or character names cannot be read.
     * @throws InvalidArgumentException If configured guild creation requirements are malformed.
     */
    public function render(
        GuildActorAccess $access,
        GuildQueries $queries,
        GuildConfiguration $configuration,
        ReadRecruitmentCharacters $names,
        GuildCreationAvailability $creation,
        ListAccountGuildRecruitment $history,
    ): View {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $owned = $access->characters($actor);
        $ids = $owned->pluck('external_character_id');
        $guildCharacters = $names->byGuild($owned);
        $guilds = $queries->guilds()->whereIn('external_id', array_keys($guildCharacters))
            ->orderBy('name')->orderBy('id')->paginate(5, ['*'], 'accountGuildsPage');
        $requests = $history->getPage($actor, $owned, $this->getPage('guildRequestsPage'));

        $sourceInvites = GameGuildInvite::query()->where($configuration->scope())
            ->whereNull('source_missing_at')->whereIn('character_id', $ids)
            ->whereIn('guild_id', $queries->guilds()->select('external_id'))
            ->latest('id')->paginate(5, ['*'], 'sourceInvitesPage');

        $inviters = GameGuild::query()->where($configuration->scope())->where(fn ($query) => $query
            ->whereIn('id', $requests->getCollection()->pluck('guild_id'))
            ->orWhereIn('external_id', $sourceInvites->getCollection()->pluck('guild_id')))->get();
        $characterIds = $requests->getCollection()->pluck('character_id')
            ->merge($sourceInvites->getCollection()->pluck('character_id'))->unique()->values()->all();

        return view('livewire.public.game-guild.account-guilds', [
            'guilds' => $guilds, 'guildCharacters' => $guildCharacters,
            'requests' => $requests,
            'liveRequestGuildIds' => $queries->guilds()
                ->whereIn('id', $requests->getCollection()->pluck('guild_id'))->pluck('id')->all(),
            'creationUnavailableReason' => $configuration->enabled('creation_enabled')
                ? $creation->reason($actor, $owned) : null,
            'sourceInvites' => $sourceInvites, 'characters' => $names->forIds($characterIds),
            'requestGuilds' => $inviters->keyBy('id'), 'sourceGuilds' => $inviters->keyBy('external_id')]);
    }
}
