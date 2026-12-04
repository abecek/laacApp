<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Membership\AuthorizeGuildMemberChange;
use App\Application\GameGuild\Membership\RequestGuildMemberChange;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Domain\GameGuild\GuildMemberAction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess") Enum parsing and Laravel validation factories only.
 */
final class GuildMemberChangeForm extends Component
{
    #[Locked]
    public ?int $guildId = null;

    #[Locked]
    public ?int $targetId = null;

    #[Locked]
    public string $action = '';

    #[Locked]
    public string $targetName = '';

    public ?int $actorId = null;

    public bool $confirmed = false;

    public ?string $statusMessage = null;

    /**
     * Open only when at least one individually authorized owned character can execute the selected action.
     *
     * @throws HttpException If no eligible actor can perform the action, or the public guard is unauthenticated.
     * @throws ValidationException If the submitted action is not supported.
     * @throws AuthorizationException If the account no longer qualifies.
     * @throws GuildActionRejectedException If target lifecycle or management prevents the action.
     * @throws ModelNotFoundException If the scoped guild, target or membership is unavailable.
     * @throws GameDriverOperationException If current source roles cannot be resolved.
     * @throws QueryException If current authority or metadata cannot be read.
     */
    #[On('open-guild-member-change')]
    public function open(int $guildId, int $targetId, string $action, GuildQueries $queries,
        AuthorizeGuildMemberChange $authorization): void
    {
        $kind = $this->kind($action);
        $guild = $queries->guilds()->findOrFail($guildId);
        $options = $authorization->options($this->actor(), $guild, $targetId, $kind);
        abort_if($options['characters']->isEmpty(), 403);
        $this->reset('actorId', 'confirmed', 'statusMessage');
        $this->resetValidation();
        $this->guildId = $guildId;
        $this->targetId = $targetId;
        $this->action = $action;
        $this->targetName = $options['target']->name;
    }

    /** Drop all transient form state; changing a target must never reuse the previously selected officer. */
    public function close(): void
    {
        $this->reset('guildId', 'targetId', 'action', 'targetName', 'actorId', 'confirmed', 'statusMessage');
        $this->resetValidation();
    }

    /**
     * Revalidate after the modal opened; no browser field or old source-role observation grants authority.
     *
     * @throws HttpException If no dialog is open or the public guard is unauthenticated.
     * @throws ValidationException If confirmation, actor selection, bridge or member policy rejects the request.
     * @throws AuthorizationException If current ownership or source roles no longer permit the action.
     * @throws ModelNotFoundException If scoped guild/target/membership disappears.
     * @throws GameDriverOperationException If source roles cannot be resolved.
     * @throws InvalidArgumentException If the management rate limit is misconfigured.
     * @throws JsonException If the immutable command cannot be encoded.
     * @throws JsonEncodingException If audit data cannot be serialized by Eloquent.
     * @throws QueryException If intent/reservation/audit persistence fails.
     * @throws PDOException If the intent transaction cannot begin, commit or roll back.
     * @throws Throwable If a transaction/model listener or reconciliation diagnostic listener fails.
     */
    public function submit(RequestGuildMemberChange $requests): void
    {
        abort_if($this->guildId === null || $this->targetId === null, 409);
        $kind = $this->kind($this->action);
        $this->validate(['confirmed' => ['accepted'], 'actorId' => $kind === GuildMemberAction::Leave
            ? ['nullable'] : ['required', 'integer', 'min:1']]);
        try {
            $requests->request($this->actor(), $this->guildId, $this->targetId, $kind, $this->actorId);
        } catch (GuildActionRejectedException|GameBridgeException $exception) {
            throw ValidationException::withMessages(['confirmed' => __($exception->getMessage())]);
        }
        $this->statusMessage = __(config('game-guilds.write_backend') === 'bridge'
            ? 'Guild operation requested. Waiting for game confirmation.'
            : 'Guild operation requested. Keep the target character logged out until confirmation.'
        );
        $this->dispatch('guild-member-change-requested');
    }

    /**
     * Read fresh choices only while a mutable dialog is open; completed submissions do not repeat source work.
     *
     * @throws HttpException If the public guard is unauthenticated while a dialog is open.
     * @throws ValidationException If dialog state contains an unsupported action.
     * @throws AuthorizationException If the account no longer qualifies.
     * @throws GuildActionRejectedException If target lifecycle or management has changed.
     * @throws ModelNotFoundException If the scoped guild/target/membership is unavailable.
     * @throws GameDriverOperationException If source roles cannot be resolved.
     * @throws QueryException If current options cannot be read.
     */
    public function render(GuildQueries $queries, AuthorizeGuildMemberChange $authorization): View
    {
        $characters = [];
        if ($this->guildId !== null && $this->targetId !== null && $this->statusMessage === null) {
            $characters = $authorization->options($this->actor(), $queries->guilds()->findOrFail($this->guildId),
                $this->targetId, $this->kind($this->action))['characters'];
        }

        return view('livewire.public.game-guild.guild-member-change-form', ['characters' => $characters]);
    }

    /** @throws ValidationException If the browser attempts an unsupported or out-of-scope operation. */
    private function kind(string $value): GuildMemberAction
    {
        return GuildMemberAction::tryFrom($value) ?? throw ValidationException::withMessages([
            'confirmed' => __('Unsupported guild action.'),
        ]);
    }

    /** @throws HttpException If there is no authenticated public account. */
    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
