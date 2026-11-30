<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\War\GuildWarConfiguration;
use App\Application\GameGuild\War\GuildWarDeclarationOptions;
use App\Application\GameGuild\War\ManageGuildWar;
use App\Application\GameGuild\War\ReadGuildWarAgreements;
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
use Livewire\WithPagination;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class GuildWarDiplomacy extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $guildId = null;

    public int $actingGuildId = 0;

    #[Locked]
    public int $enemyGuildId = 0;

    public string $enemySearch = '';

    public int $days = 7;

    public int $frags = 100;

    public bool $unilateral = false;

    #[Locked]
    public bool $showDeclaration = false;

    public ?string $notice = null;

    /** @var array{agreementId: int, guildId: int, action: string, label: string, guild: string,
     *     leader: string, aggressor: string, defender: string}|null
     */
    #[Locked]
    public ?array $pendingWarAction = null;

    /**
     * Prefill validated operator defaults without trusting them as submitted conditions.
     *
     * @throws InvalidArgumentException If operator defaults are malformed.
     */
    public function mount(GuildWarConfiguration $configuration): void
    {
        $this->days = $configuration->number('default_duration_days', 1);
        $this->frags = $configuration->number('default_frag_limit', 1);
    }

    /**
     * On a guild profile the opponent is fixed; a single other owned leader is selected automatically.
     *
     * @throws AuthorizationException If current account eligibility changes.
     * @throws QueryException If owned leaders or the target cannot be read.
     * @throws ModelNotFoundException If the profile guild is no longer available.
     * @throws ValidationException If there is no eligible attacking guild.
     */
    public function openDeclaration(GuildWarDeclarationOptions $options): void
    {
        if (! $options->allowsDeclarations()) {
            $this->addError('war', __('Guild wars are set to read only.'));

            return;
        }
        $this->pendingWarAction = null;
        $this->resetValidation();
        $this->reset('enemySearch', 'enemyGuildId', 'actingGuildId', 'unilateral', 'notice');
        if ($this->guildId !== null) {
            $this->enemyGuildId = $options->target($this->guildId)->id;
        }
        $leaders = $options->leaders($this->actor())->where('id', '!=', $this->enemyGuildId);
        if ($leaders->isEmpty()) {
            throw ValidationException::withMessages([
                'war' => __('You have no eligible leader in another guild.'),
            ]);
        }
        $this->actingGuildId = $leaders->count() === 1 ? $leaders->first()->id : 0;
        $this->showDeclaration = true;
    }

    /** Dismiss either modal without mutations; discard selections/errors and let the dialog restore focus. */
    public function closeModal(): void
    {
        $this->reset('showDeclaration', 'enemyGuildId', 'enemySearch', 'actingGuildId', 'unilateral');
        $this->pendingWarAction = null;
        $this->resetValidation();
    }

    /** A new leader selection invalidates any opponent chosen on the general wars page. */
    public function updatedActingGuildId(): void
    {
        if ($this->guildId === null) {
            $this->reset('enemyGuildId', 'enemySearch');
        }
        $this->resetValidation();
    }

    /**
     * Search results select one scoped opponent; the fixed profile opponent cannot be replaced via a forged call.
     *
     * @throws HttpException If the dialog is closed or this is a fixed-target profile.
     * @throws ModelNotFoundException If the selected guild is no longer available.
     * @throws QueryException If local target data cannot be read.
     * @throws ValidationException If the actor selects the attacking guild as its own opponent.
     */
    public function selectOpponent(int $guildId, GuildWarDeclarationOptions $options): void
    {
        abort_unless($this->showDeclaration && $this->guildId === null, 409);
        if ($guildId === $this->actingGuildId) {
            throw ValidationException::withMessages(['war' => __('Choose two different guilds.')]);
        }
        $this->enemyGuildId = $options->target($guildId)->id;
        $this->reset('enemySearch');
        $this->resetValidation();
    }

    /** @throws HttpException If a forged call attempts to replace the profile's fixed opponent. */
    public function clearOpponent(): void
    {
        abort_unless($this->showDeclaration && $this->guildId === null, 409);
        $this->reset('enemyGuildId', 'enemySearch');
        $this->resetValidation();
    }

    /**
     * Public Livewire actions reauthorize in the application layer, regardless of visible button state.
     *
     * Lost leadership is shown beside Confirm; the application still rechecks current source authority.
     *
     * @throws ValidationException If presets or rate limits reject the submission.
     * @throws GameDriverOperationException If the source authority driver cannot initialize.
     * @throws InvalidArgumentException If operator rules or source configuration are invalid.
     * @throws QueryException If local/source data or persistence fails.
     * @throws JsonEncodingException If intent or audit model data cannot be serialized.
     * @throws PDOException If source/local transaction setup or commit fails.
     * @throws RuntimeException If the bounded source membership read overflows.
     * @throws Throwable If source authority or transactional persistence fails.
     * @throws HttpException If the declaration dialog is closed.
     */
    public function declare(ManageGuildWar $manager, GuildWarDeclarationOptions $options): void
    {
        abort_unless($this->showDeclaration, 409);
        $this->resetValidation();
        $this->validate(['actingGuildId' => ['required', 'integer', 'min:1'],
            'enemyGuildId' => ['required', 'integer', 'min:1']], [
                'actingGuildId.min' => __('Choose the guild whose leader will declare war.'),
                'enemyGuildId.min' => __('Choose an opposing guild.'),
            ]);
        $targetId = $this->guildId ?? $this->enemyGuildId;
        if ($this->actingGuildId === $targetId) {
            $this->addError('war', __('Choose two different guilds.'));

            return;
        }
        try {
            $options->target($targetId);
            $manager->declare($this->actor(), $this->actingGuildId, $targetId,
                $this->days, $this->frags, $this->unilateral ? 'unilateral' : 'consensual');
            $this->notice = __('War declaration recorded. Starting requires game confirmation.');
            $this->showDeclaration = false;
            $this->resetValidation();
        } catch (GuildActionRejectedException $exception) {
            $this->addError('war', __($exception->getMessage()));
        } catch (ModelNotFoundException) {
            $this->addError('war', __('The selected guild is no longer available.'));
        } catch (AuthorizationException) {
            $this->addError('war', __('You can no longer declare war for this guild.'));
        }
    }

    /**
     * Never claim peace/surrender has completed before the source acknowledges the immutable command.
     *
     * @throws AuthorizationException If current ownership is absent.
     * @throws ValidationException If the account's mutation allowance is exhausted.
     * @throws GameDriverOperationException If the source authority driver cannot initialize.
     * @throws InvalidArgumentException If source/rate-limit configuration is invalid.
     * @throws QueryException If local/source data or persistence fails.
     * @throws ModelNotFoundException If the scoped agreement disappeared.
     * @throws JsonEncodingException If result or audit data cannot be serialized.
     * @throws PDOException If source/local transaction setup or commit fails.
     * @throws RuntimeException If the bounded source membership read overflows.
     * @throws Throwable If source verification or persistence fails.
     * @throws HttpException If confirmation has not been opened or was already completed/cancelled.
     */
    public function act(ManageGuildWar $manager): void
    {
        abort_unless($this->pendingWarAction !== null, 409);
        $this->resetValidation();
        try {
            $manager->act($this->actor(), $this->pendingWarAction['agreementId'],
                $this->pendingWarAction['guildId'], $this->pendingWarAction['action']);
            $this->notice = __('War request recorded. Game changes require game confirmation.');
            $this->pendingWarAction = null;
            $this->resetValidation();
        } catch (GuildActionRejectedException $exception) {
            $this->addError('war', __($exception->getMessage()));
        }
    }

    /**
     * Opening is read-only; confirmation rechecks source authority and state through the application action.
     *
     * @throws AuthorizationException If the visitor is not authenticated or current ownership changes.
     * @throws ModelNotFoundException If the scoped agreement is unavailable.
     * @throws QueryException If local ownership or agreement context cannot be read.
     * @throws HttpException If the selected guild is not an owned participant or the action is unsupported.
     */
    public function openWarAction(int $agreementId, int $guildId, string $action,
        ReadGuildWarAgreements $agreements, GuildWarDeclarationOptions $options): void
    {
        $labels = ['accept' => 'Accept', 'reject' => 'Reject', 'withdraw' => 'Withdraw', 'peace' => 'Propose peace',
            'accept_peace' => 'Accept peace', 'reject_peace' => 'Reject peace',
            'withdraw_peace' => 'Withdraw peace', 'surrender' => 'Surrender'];
        abort_unless(isset($labels[$action]), 403);
        $war = $agreements->query($this->guildId)->findOrFail($agreementId);
        $leader = $options->leaders($this->actor())->firstWhere('id', $guildId);
        abort_unless($leader !== null && in_array($guildId, [$war->guild_one_id, $war->guild_two_id], true), 403);
        $this->resetValidation();
        $this->showDeclaration = false;
        $this->notice = null;
        $this->pendingWarAction = ['agreementId' => $war->id, 'guildId' => $guildId, 'action' => $action,
            'label' => $labels[$action], 'guild' => $leader->name, 'leader' => $leader->leader_name ?? '',
            'aggressor' => $war->identities['one']['name'], 'defender' => $war->identities['two']['name']];
    }

    /**
     * Render only local observations; source ownership checks belong to mutation submission.
     *
     * @throws QueryException If local guild/character/agreement projections cannot be read.
     * @throws AuthorizationException If a signed-in account loses eligibility while the component renders.
     * @throws InvalidArgumentException If configured preset lists are invalid.
     */
    public function render(ReadGuildWarAgreements $agreements, GuildConfiguration $configuration,
        GuildWarConfiguration $rules, GuildWarDeclarationOptions $options): View
    {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);
        $user = auth()->user();
        $leaders = $options->leaders($user instanceof User ? $user : null);
        $opponent = null;
        try {
            if ($this->enemyGuildId > 0) {
                $opponent = $options->target($this->guildId ?? $this->enemyGuildId);
            }
        } catch (ModelNotFoundException) {
            // Keep the modal open so a stale target yields feedback beside Confirm, not a page-level 404.
        }

        return view('livewire.public.game-guild.guild-war-diplomacy', [
            'agreements' => $agreements->query($this->guildId)->latest('id')->paginate(10, pageName: 'agreements'),
            'leaders' => $leaders,
            'allowsDeclarations' => $options->allowsDeclarations(), 'statistics' => $agreements,
            // Only a guild profile fixes the opponent. A picked target must not remove leader choices globally.
            'declarers' => $this->guildId === null ? $leaders : $leaders->where('id', '!=', $this->guildId),
            'opponent' => $opponent,
            'enemies' => $this->showDeclaration && $this->guildId === null
                ? $options->opponents($this->enemySearch, $this->actingGuildId) : collect(),
            'durations' => $rules->presets('duration_days'), 'limits' => $rules->presets('frag_limits'),
        ]);
    }

    /** @throws AuthorizationException If a forged guest invocation bypasses the authenticated UI. */
    private function actor(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
