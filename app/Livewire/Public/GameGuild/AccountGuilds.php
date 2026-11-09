<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameGuild\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\ManageGuildRecruitment;
use App\Application\GameGuild\ReadRecruitmentCharacters;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuildInvite;
use App\Models\GameGuild\GameGuildMembership;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithPagination;
use PDOException;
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

    /**
     * @throws ValidationException If the request is no longer pending or the request rate is exceeded.
     * @throws AuthorizationException If the invited character is no longer owned by an eligible account.
     * @throws ModelNotFoundException If the request or guild disappears before reading or locking.
     * @throws QueryException If cancellation and its audit cannot be persisted.
     * @throws InvalidArgumentException If the configured request allowance is malformed.
     * @throws PDOException If the cancellation transaction cannot begin, commit or roll back.
     * @throws Throwable If the cancellation action propagates a transaction lifecycle failure.
     */
    public function cancel(int $requestId, ManageGuildRecruitment $recruitment): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            $recruitment->decide($actor, GuildRecruitmentRequest::query()->findOrFail($requestId), 'cancel');
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['request' => __($exception->getMessage())]);
        }
    }

    public function render(GuildActorAccess $access, GuildQueries $queries, GuildConfiguration $configuration,
        ReadRecruitmentCharacters $names): View
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        $ids = $access->characters($actor)->pluck('external_character_id');
        $guildIds = GameGuildMembership::query()->where($configuration->scope())->whereNull('source_missing_at')
            ->whereIn('character_id', $ids)->pluck('guild_id');
        $guilds = $queries->guilds()->whereIn('external_id', $guildIds)->orderBy('name')->get();
        $requests = GuildRecruitmentRequest::query()->whereIn('character_id', $ids)
            ->whereIn('guild_id', $queries->guilds()->select('id'))
            ->whereIn('state', ['pending', 'cancelled', 'rejected'])->where('expires_at', '>', now())
            ->latest('id')->paginate(10, ['*'], 'guildRequestsPage');

        $sourceInvites = GameGuildInvite::query()->where($configuration->scope())
            ->whereNull('source_missing_at')->whereIn('character_id', $ids)
            ->whereIn('guild_id', $queries->guilds()->select('external_id'))
            ->latest('id')->paginate(10, ['*'], 'sourceInvitesPage');

        $inviters = $queries->guilds()->where(fn ($query) => $query
            ->whereIn('id', $requests->getCollection()->pluck('guild_id'))
            ->orWhereIn('external_id', $sourceInvites->getCollection()->pluck('guild_id')))->get();
        $characterIds = $requests->getCollection()->pluck('character_id')
            ->merge($sourceInvites->getCollection()->pluck('character_id'))->unique()->values()->all();

        return view('livewire.public.game-guild.account-guilds', ['guilds' => $guilds, 'requests' => $requests,
            'sourceInvites' => $sourceInvites, 'characters' => $names->forIds($characterIds),
            'requestGuilds' => $inviters->keyBy('id'), 'sourceGuilds' => $inviters->keyBy('external_id')]);
    }
}
