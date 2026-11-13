<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\CreateGuild;
use App\Application\GameGuild\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildCreationAvailability;
use App\Domain\GameGuild\GuildActionRejectedException;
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

    public function mount(): void
    {
        $this->requestKey = (string) Str::ulid();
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
            $creation->create($user, $this->characterId, $this->name, $this->requestKey,
                ['short_description' => $this->shortDescription, 'description' => $this->description]);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['creation_rejected'])) {
                $this->requestKey = (string) Str::ulid();
            }
            throw $exception;
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['name' => __($exception->getMessage())]);
        }
        $this->statusMessage = __('The guild was created. Refresh My Account if synchronization is still pending.');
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
    ): View {
        abort_unless($configuration->enabled('creation_enabled'), 404);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return view('livewire.public.game-guild.create-guild-form', [
            'characters' => $availability->withoutGuild($access->characters($user)),
            'minimumLevel' => $configuration->number('minimum_level'),
            'shortDescriptionMaximumLength' => $configuration->shortDescriptionMaximumLength(),
            'descriptionMaximumLength' => $configuration->descriptionMaximumLength(),
            'premiumRequired' => $configuration->enabled('premium_required')]);
    }
}
