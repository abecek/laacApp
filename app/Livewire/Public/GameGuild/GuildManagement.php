<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\VerifyGuildOfficer;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Naming\RequestGuildRename;
use App\Application\GameGuild\Settings\ManageGuildSettings;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameBridge\GameBridgeOperation;
use App\Models\GameGuild\GameGuild;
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
final class GuildManagement extends Component
{
    #[Locked]
    public int $guildId;

    #[Locked]
    public ?string $renameCommandId = null;

    public string $newGuildName = '';

    public ?string $renameMessage = null;

    public string $description = '';

    public string $shortDescription = '';

    public string $recruitmentMode = 'invitation_only';

    public string $inviterRole = 'vice_leader';

    public int $minimumLevel = 1;

    public bool $premiumRequired = false;

    public ?int $actorCharacterId = null;

    public ?string $statusMessage = null;

    /**
     * @throws AuthorizationException If the account no longer qualifies for guild management.
     * @throws ModelNotFoundException If the guild is absent from the active source scope.
     * @throws QueryException If current ownership/source leadership cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the leadership check.
     */
    public function mount(GuildQueries $queries, VerifyGuildOfficer $officers, ManageGuildSettings $settings): void
    {
        $guild = $queries->guilds()->findOrFail($this->guildId);
        abort_unless(
            $officers->role($this->actor(), $guild) === 'leader',
            403,
            __('Only the current guild leader can access guild management.'),
        );
        $this->description = $guild->description ?? '';
        $this->shortDescription = $guild->short_description ?? '';
        $this->recruitmentMode = $guild->recruitment_mode;
        $this->inviterRole = $guild->inviter_role;
        $this->minimumLevel = $guild->minimum_level;
        $this->premiumRequired = $guild->premium_required;
        $actors = $settings->actors($this->actor(), $guild);
        $this->actorCharacterId = $actors->count() === 1 ? $actors->first()?->id : null;
    }

    /**
     * @throws AuthorizationException If current source leadership no longer permits settings changes.
     * @throws GameDriverOperationException If the source driver cannot initialize for the leadership check.
     * @throws ValidationException If presentation settings or the management rate are invalid.
     * @throws ModelNotFoundException If the scoped guild disappears before reading or locking.
     * @throws QueryException If current authority or the local settings/audit cannot be persisted.
     * @throws JsonEncodingException If the settings audit cannot be serialized by Eloquent.
     * @throws InvalidArgumentException If the configured management allowance is malformed.
     * @throws HttpException If source scope or guild lifecycle changes before persistence.
     * @throws PDOException If the settings transaction cannot begin, commit or roll back.
     * @throws Throwable If the settings action propagates a transaction lifecycle failure.
     */
    public function save(ManageGuildSettings $settings, GuildQueries $queries): void
    {
        $this->statusMessage = null;
        $this->resetValidation();
        $settings->update($this->actor(), $queries->guilds()->findOrFail($this->guildId), [
            'description' => $this->description, 'short_description' => $this->shortDescription,
            'recruitment_mode' => $this->recruitmentMode,
            'inviter_role' => $this->inviterRole, 'minimum_level' => $this->minimumLevel,
            'premium_required' => $this->premiumRequired,
        ], $this->actorCharacterId);
        $this->statusMessage = __('Guild settings saved.');
    }

    /**
     * @throws AuthorizationException If the account no longer qualifies for guild management.
     * @throws ModelNotFoundException If the guild is absent from the active source scope.
     * @throws QueryException If current ownership/source leadership cannot be read.
     * @throws GameDriverOperationException If the source driver cannot initialize for the leadership check.
     * @throws InvalidArgumentException If configured description limits are invalid.
     */
    public function render(GuildQueries $queries, VerifyGuildOfficer $officers, GuildConfiguration $configuration,
        ManageGuildSettings $settings): View
    {
        $guild = $queries->guilds()->findOrFail($this->guildId);
        $actor = $this->actor();
        $role = $officers->role($actor, $guild);
        abort_unless($role === 'leader', 403, __('Only the current guild leader can access guild management.'));

        return view('livewire.public.game-guild.guild-management', ['guild' => $guild, 'role' => $role,
            'actors' => $settings->actors($actor, $guild),
            'canRenameGuild' => app(RequestGuildRename::class)->isEnabled($guild),
            'renameReason' => $this->getRenameReason($guild),
            'shortDescriptionMaximumLength' => $configuration->shortDescriptionMaximumLength(),
            'descriptionMaximumLength' => $configuration->descriptionMaximumLength()]);
    }

    /** Validate and queue a rename without allowing the client to supply source guild or leader IDs. */
    public function renameGuild(RequestGuildRename $rename, GuildQueries $queries): void
    {
        $this->renameMessage = null;
        $this->resetValidation();
        try {
            $command = $rename->request(
                $this->actor(),
                $queries->guilds()->findOrFail($this->guildId),
                $this->newGuildName,
            );
            $this->renameCommandId = $command->id;
            $this->renameMessage = __('Guild rename queued. The new name appears after the game confirms it.');
            $this->refreshRename();
        } catch (GuildActionRejectedException|GameBridgeException $exception) {
            $this->addError('newGuildName', __($exception->getMessage()));
        } catch (ValidationException $exception) {
            $this->addError('newGuildName', $exception->errors()['name'][0] ?? $exception->getMessage());
        }
    }

    /** Read only the result of this user's previously submitted rename. */
    public function refreshRename(): void
    {
        if ($this->renameCommandId === null) {
            return;
        }

        $command = GameBridgeOperation::query()->where('user_id', $this->actor()->id)
            ->where('operation', RequestGuildRename::OPERATION)->findOrFail($this->renameCommandId);
        if ($command->finalized_at === null) {
            return;
        }

        $this->renameCommandId = null;
        if ($command->state === 'applied') {
            $this->newGuildName = '';
            $this->renameMessage = __('Guild renamed.');

            return;
        }

        $this->renameMessage = null;
        $this->addError('newGuildName', $command->result_code === 'name_taken'
            ? __('This guild name is already taken.') : __('The game declined the guild rename.'));
    }

    /** Read the public explanation for the current guild hold. */
    private function getRenameReason(GameGuild $guild): ?string
    {
        if ($guild->name_hold_operation_id === null) {
            return null;
        }
        $hold = $guild->operations()->whereKey($guild->name_hold_operation_id)
            ->where('action', 'require_rename')->first();
        $reason = $hold?->payload['player_reason'] ?? null;

        return is_string($reason) ? $reason : null;
    }

    /** Resolve a fresh public guard identity rather than accepting an actor ID from component state. */
    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
