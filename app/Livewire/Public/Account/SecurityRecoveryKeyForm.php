<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Account\GenerateInitialPublicUserRecoveryKey;
use App\Application\Account\RequestPublicUserRecoveryKeyChange;
use App\Application\Auth\PublicAuthConfiguration;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

final class SecurityRecoveryKeyForm extends Component
{
    public ?string $generatedRecoveryKey = null;

    public ?string $statusMessage = null;

    public ?string $errorMessage = null;

    public bool $showConfirm = false;

    /**
     * Render current recovery-key actions and one-time generated key state.
     */
    public function render(PublicAuthConfiguration $authConfig): View
    {
        $user = $this->publicUser();

        $pendingChange = $this->pendingRecoveryKeyChange($user);

        return view('livewire.public.account.security-recovery-key-form', [
            'hasActiveRecoveryKey' => $this->hasActiveRecoveryKey($user),
            'recoveryKeyGeneratedAt' => $user->getAttribute('recovery_key_generated_at'),
            'pendingRecoveryKeyChange' => $pendingChange,
            'openCancellationSupportTicket' => $this->openCancellationSupportTicket($pendingChange),
            'changeAvailableAt' => $this->changeAvailableAt($user, $authConfig),
            'recoveryKeyChangeMode' => $authConfig->recoveryKeyChangeMode(),
        ]);
    }

    /**
     * Generate the first recovery key for an account that does not have one yet.
     */
    public function generateInitial(GenerateInitialPublicUserRecoveryKey $generateRecoveryKey): void
    {
        $this->resetFeedback();
        $this->showConfirm = false;

        try {
            $generatedKey = $generateRecoveryKey->generate($this->publicUser());
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not generate your recovery key right now. Please try again later.';

            return;
        }

        $this->generatedRecoveryKey = $generatedKey->recoveryKey;
        $this->statusMessage = 'Recovery key generated. Store it offline now; it will not be shown again.';
    }

    /**
     * Open the confirmation modal before generating the first recovery key.
     */
    public function confirmInitialGeneration(): void
    {
        $this->resetFeedback();
        $this->showConfirm = true;
    }

    /**
     * Close the initial recovery-key confirmation modal without changing account state.
     */
    public function cancelInitialGeneration(): void
    {
        $this->showConfirm = false;
    }

    /**
     * Request a delayed recovery-key change when configuration allows self-service rotation.
     */
    public function requestChange(RequestPublicUserRecoveryKeyChange $changeRequest): void
    {
        $this->resetFeedback();

        try {
            $generatedKey = $changeRequest->request($this->publicUser());
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        } catch (Throwable) {
            $this->errorMessage = 'We could not request a recovery key change right now. Please try again later.';

            return;
        }

        $this->generatedRecoveryKey = $generatedKey->recoveryKey;
        $this->statusMessage = 'Recovery key change requested. Store the new key offline now; it will activate later.';
    }

    /**
     * Clear sensitive generated key state from the current Livewire component response.
     */
    public function hideGeneratedKey(): void
    {
        $this->generatedRecoveryKey = null;
        $this->statusMessage = null;
    }

    private function resetFeedback(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->generatedRecoveryKey = null;
        $this->statusMessage = null;
        $this->errorMessage = null;
    }

    private function publicUser(): User
    {
        $user = auth()->user();

        assert($user instanceof User);

        return $user;
    }

    private function hasActiveRecoveryKey(User $user): bool
    {
        return $user->getRawOriginal('recovery_key_hash') !== null
            && $user->getRawOriginal('recovery_key_revoked_at') === null;
    }

    private function pendingRecoveryKeyChange(User $user): ?UserRecoveryKeyChangeRequest
    {
        /** @var UserRecoveryKeyChangeRequest|null $changeRequest */
        $changeRequest = $user->recoveryKeyChangeRequests()
            ->with('cancellationSupportTicket')
            ->where('status', RecoveryKeyChangeStatus::Pending->value)
            ->latest('requested_at')
            ->first();

        return $changeRequest;
    }

    private function openCancellationSupportTicket(?UserRecoveryKeyChangeRequest $changeRequest): ?SupportTicket
    {
        $ticket = $changeRequest?->cancellationSupportTicket;

        if (! $ticket instanceof SupportTicket) {
            return null;
        }

        if ($ticket->public_access_mode !== SupportTicketPublicAccessMode::AccountUser) {
            return null;
        }

        return $ticket->status->isOpen() ? $ticket : null;
    }

    /**
     * Resolve when recovery-key change becomes available after the last generation.
     */
    private function changeAvailableAt(User $user, PublicAuthConfiguration $authConfig): ?Carbon
    {
        $generatedAt = $user->getAttribute('recovery_key_generated_at');

        if (! $generatedAt instanceof Carbon) {
            return null;
        }

        $availableAt = $generatedAt->copy()->addSeconds(
            $authConfig->recoveryKeyChangeAfterGenerationCooldownSeconds(),
        );

        return $availableAt->isFuture() ? $availableAt : null;
    }
}
