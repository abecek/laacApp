<?php

declare(strict_types=1);

namespace App\Livewire\Public\GameGuild;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\Lifecycle\InspectGuildLifecycle;
use App\Application\GameGuild\Lifecycle\ManageGuildLifecycle;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException;
use PragmaRX\Google2FA\Exceptions\InvalidCharactersException;
use PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final class GuildLifecycleForm extends Component
{
    #[Locked]
    public int $guildId;

    #[Locked]
    public string $action = '';

    public string $targetId = '';

    public string $password = '';

    public string $code = '';

    public bool $confirmed = false;

    public ?string $statusMessage = null;

    /**
     * Select only supported lifecycle confirmation dialogs.
     *
     * @throws HttpException If the requested modal action is unsupported.
     */
    public function open(string $action): void
    {
        abort_unless(in_array($action, ['transfer', 'dissolve'], true), 422);
        $this->close();
        $this->action = $action;
    }

    /** Clear secrets and transient confirmation state on every close/reopen. */
    public function close(): void
    {
        $this->reset('action', 'targetId', 'password', 'code', 'confirmed');
        $this->resetValidation();
    }

    /**
     * Keep validation in the themed form; the use case rechecks all authority and credentials at submission.
     *
     * @throws ValidationException If form, source authority, credentials or bridge prerequisites reject submission.
     * @throws Throwable If authorization/transaction/reporting extensions propagate an unhandled failure.
     * @throws AuthorizationException If current actor authority is absent or revoked.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws JsonException If immutable command evidence cannot be encoded.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     * @throws DecryptException If the stored MFA secret cannot be decrypted.
     * @throws InvalidCharactersException If a stored MFA secret contains invalid characters.
     * @throws SecretKeyTooShortException If the stored MFA secret is too short.
     * @throws IncompatibleWithGoogleAuthenticatorException If the stored MFA secret is incompatible.
     */
    public function submit(ManageGuildLifecycle $manage): void
    {
        $this->resetValidation();
        $user = $this->actor();
        $this->validate(['action' => ['required', 'in:transfer,dissolve'], 'confirmed' => ['accepted'],
            'targetId' => $this->action === 'transfer' ? ['required', 'string', 'max:128'] : ['nullable'],
            'password' => ['required', 'string'],
            'code' => $user->hasPublicTwoFactorAuthentication() ? ['required', 'string'] : ['nullable', 'string']]);
        try {
            $operation = $manage->request($user, $this->guildId, $this->action,
                $this->action === 'transfer' ? $this->targetId : null, $this->password, $this->code);
        } catch (GuildActionRejectedException|GameBridgeException $exception) {
            throw ValidationException::withMessages(['guild' => __($exception->getMessage())]);
        } finally {
            $this->reset('password', 'code');
        }
        $this->close();
        $this->statusMessage = $operation->action === 'dissolve'
            ? __('Guild dissolution scheduled.') : __('Leadership transfer requested. Awaiting game confirmation.');
    }

    /**
     * @throws ValidationException If cancellation is no longer permitted.
     * @throws Throwable If source authorization/transaction extensions fail.
     * @throws AuthorizationException If current actor authority is absent or revoked.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     */
    public function cancelDissolution(ManageGuildLifecycle $manage): void
    {
        try {
            $manage->cancel($this->actor(), $this->guildId);
        } catch (GuildActionRejectedException $exception) {
            throw ValidationException::withMessages(['guild' => __($exception->getMessage())]);
        }
        $this->statusMessage = __('Guild dissolution cancelled.');
    }

    /**
     * Read bounded current vice-leader choices privately; source failures never imply empty/deleted guild state.
     *
     * @throws Throwable If reporting or local persistence/view extensions fail.
     * @throws AuthorizationException If current actor authority is absent or revoked.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws HttpException If the request or authenticated view context is invalid.
     */
    public function render(InspectGuildLifecycle $inspect, GuildConfiguration $configuration,
        GuildActorAccess $access): View
    {
        $user = $this->actor();
        $access->user($user);
        abort_unless($configuration->enabled('management_enabled'), 403);
        $guild = GameGuild::query()->where($configuration->scope())->whereNull('deleted_at')
            ->whereNull('source_missing_at')->findOrFail($this->guildId);
        $source = null;
        try {
            $source = $inspect->read($guild);
        } catch (Throwable $exception) {
            report($exception);
        }
        $owned = $access->characters($user)->pluck('external_character_id')->all();
        $leader = $source !== null && in_array($source->owner, $owned, true);
        abort_unless($leader || in_array($guild->leader_id, $owned, true)
            || $source !== null && count(array_intersect(array_column($source->members, 'id'), $owned)) > 0, 403);
        $choices = $leader ? array_values(array_filter($source->members,
            static fn ($member): bool => $member['eligible'] && $member['role'] === 2)) : [];
        $pending = GuildLifecycleOperation::query()->where('active_guild_id', $guild->id)->first();
        $latest = GuildLifecycleOperation::query()->where('guild_id', $guild->id)->latest('id')->first();

        return view('livewire.public.game-guild.guild-lifecycle-form', ['guild' => $guild, 'leader' => $leader,
            'choices' => $choices, 'pending' => $pending, 'latest' => $latest,
            'memberCount' => app(GuildQueries::class)->memberCount($guild),
            'twoFactor' => $user->hasPublicTwoFactorAuthentication(),
            'delayHours' => $configuration->number('deletion_delay_hours', 1, 8760)]);
    }

    /**
     * Read the authenticated guard identity; never trust a user ID from component state.
     *
     * @throws HttpException If the authenticated guard has no public-user identity.
     */
    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
