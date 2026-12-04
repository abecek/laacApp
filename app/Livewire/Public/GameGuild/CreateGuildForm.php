<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\Creation\CreateGuild;
use App\Application\GameGuild\Creation\GuildCreationAvailability;
use App\Application\GameGuild\Creation\RequestRuntimeGuildCreation;
use App\Application\GameGuild\GuildConfiguration;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GuildOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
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
final class CreateGuildForm extends Component
{
    public string $name = '';

    public string $shortDescription = '';

    public string $description = '';

    public ?int $characterId = null;

    #[Locked]
    public string $requestKey;

    public ?string $statusMessage = null;

    #[Locked]
    public bool $pending = false;

    public function mount(GuildConfiguration $configuration): void
    {
        $this->requestKey = (string) Str::ulid();
        $previous = GuildOperation::query()->where($configuration->scope())->where('user_id', auth()->id())
            ->where('action', 'create')->whereNotNull('payload->bridge_id')
            ->whereIn('state', ['prepared', 'game_committed'])->latest('id')->first();
        if ($previous !== null) {
            $this->requestKey = $previous->operation_key;
            $this->showRuntimeStatus($previous);
        }
    }

    /**
     * @throws ValidationException If input, source rejection or an ambiguous creation result rejects submission.
     * @throws AuthorizationException If verified ownership or account eligibility changes.
     * @throws HttpException If no public account is authenticated.
     * @throws ModelNotFoundException If the actor disappears before the intent lock is acquired.
     * @throws QueryException If local intent or publication metadata cannot be persisted.
     * @throws JsonEncodingException If creation metadata cannot be serialized in the operation journal.
     * @throws GameDriverOperationException If the active driver cannot be resolved before a source write.
     * @throws InvalidArgumentException If operator name, rate or creation requirements are malformed.
     * @throws PDOException If the local intent transaction cannot begin, commit or roll back.
     * @throws Throwable If the creation action propagates a local transaction lifecycle failure.
     */
    public function submit(CreateGuild $creation): void
    {
        $this->validate(['name' => ['required', 'string', 'max:255'], 'characterId' => ['required', 'integer']]);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            $operation = $creation->create($user, $this->characterId, $this->name, $this->requestKey,
                ['short_description' => $this->shortDescription, 'description' => $this->description]);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['creation_rejected'])) {
                $this->requestKey = (string) Str::ulid();
            }
            throw $exception;
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['name' => __($exception->getMessage())]);
        }
        if (isset($operation->payload['bridge_id'])) {
            $this->showRuntimeStatus($operation);

            return;
        }

        $this->statusMessage = __('The guild was created. Refresh My Account if synchronization is still pending.');
    }

    /**
     * Update the status of the authenticated owner's creation request.
     */
    public function poll(GuildConfiguration $configuration): void
    {
        if (! $this->pending || auth()->id() === null) {
            return;
        }
        $operation = GuildOperation::query()->where($configuration->scope())->where('user_id', auth()->id())
            ->where('action', 'create')->where('operation_key', $this->requestKey)->first();
        if ($operation !== null) {
            $this->showRuntimeStatus($operation);
        }
    }

    /**
     * @throws AuthorizationException If the owner cannot manage guild participation.
     * @throws HttpException If creation is disabled or no public account is authenticated.
     * @throws QueryException If eligible characters cannot be read.
     * @throws InvalidArgumentException If configured creation or description limits are invalid.
     */
    public function render(
        GuildActorAccess $access,
        GuildConfiguration $configuration,
        GuildCreationAvailability $availability,
        RequestRuntimeGuildCreation $runtime,
    ): View {
        abort_unless($configuration->enabled('creation_enabled'), 404);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $runtimeEnabled = $configuration->usesRuntime();

        return view('livewire.public.game-guild.create-guild-form', [
            'runtimeEnabled' => $runtimeEnabled,
            'runtimeUnavailable' => $runtimeEnabled && ! $this->pending && $this->statusMessage === null
                ? $runtime->getUnavailableReason() : null,
            'characters' => $availability->withoutGuild($access->characters($user)),
            'minimumLevel' => $configuration->number('minimum_level'),
            'shortDescriptionMaximumLength' => $configuration->shortDescriptionMaximumLength(),
            'descriptionMaximumLength' => $configuration->descriptionMaximumLength(),
            'premiumRequired' => $configuration->enabled('premium_required')]);
    }

    /** Present only terminal, locally finalized results as success or rejection. */
    private function showRuntimeStatus(GuildOperation $operation): void
    {
        $this->pending = ! in_array($operation->state, ['confirmed', 'failed'], true);
        if ($operation->state === 'failed') {
            $message = match ($operation->payload['result_code'] ?? null) {
                'name_taken' => 'This guild name is already in use.',
                'already_member' => 'The selected leader must be without a guild.',
                'leadership_limit' => 'The account has reached its guild leadership limit.',
                'premium_required' => 'Premium is required to create a guild.',
                'character_too_new' => 'The selected character is too new to create a guild.',
                'banned' => 'The game account is banned.',
                'expired' => 'Guild creation expired before the game could process it. Please try again.',
                default => 'The game declined the guild creation request. Check the requirements and try again.',
            };
            $this->statusMessage = null;
            $this->requestKey = (string) Str::ulid();
            $this->addError('name', __($message));

            return;
        }

        $this->statusMessage = $this->pending ? __('A guild creation is awaiting confirmation.')
            : __('The guild was created.');
    }
}
