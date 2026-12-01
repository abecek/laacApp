<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Consent\Data\AgreementPreferenceItemData;
use App\Application\Consent\UpdateOptionalAgreementPreference;
use App\Application\Consent\UserAgreementPreferenceReader;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class AgreementPreferenceForm extends Component
{
    public ?int $openAgreementId = null;

    private UserAgreementPreferenceReader $preferenceReader;

    /**
     * Resolve preference read state without serializing services into Livewire component state.
     */
    public function boot(UserAgreementPreferenceReader $preferenceReader): void
    {
        $this->preferenceReader = $preferenceReader;
    }

    /**
     * Render current required agreements as read-only and optional agreements as mutable preferences.
     */
    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('livewire.public.account.agreement-preference-form', [
            'requiredAgreements' => $this->preferenceReader->currentRequiredForUser($user),
            'optionalAgreements' => $this->preferenceReader->currentOptionalForUser($user),
            'openAgreement' => $this->openAgreement($user),
        ]);
    }

    /**
     * Open an agreement modal for reading without changing acceptance or preference state.
     */
    public function openAgreementModal(int $agreementVersionId): void
    {
        $this->openAgreementId = $agreementVersionId;
    }

    /**
     * Close the currently open agreement modal.
     */
    public function closeAgreementModal(): void
    {
        $this->openAgreementId = null;
    }

    /**
     * Toggle only current optional agreement preferences; required agreements remain read-only.
     */
    public function toggleOptional(int $agreementVersionId, UpdateOptionalAgreementPreference $preferenceUpdater): void
    {
        /** @var User $user */
        $user = auth()->user();
        $currentAgreement = $this->optionalAgreement($user, $agreementVersionId);

        if ($currentAgreement === null) {
            return;
        }

        $preferenceUpdater->update($user, $agreementVersionId, ! $currentAgreement->isAccepted);

        session()->flash('status', __('Agreement preference updated.'));
    }

    /**
     * Resolve a modal item from server-selected current agreement versions.
     */
    private function openAgreement(User $user): ?AgreementPreferenceItemData
    {
        if ($this->openAgreementId === null) {
            return null;
        }

        $currentAgreements = [
            ...$this->preferenceReader->currentRequiredForUser($user),
            ...$this->preferenceReader->currentOptionalForUser($user),
        ];

        foreach ($currentAgreements as $agreement) {
            if ($agreement->agreementVersionId === $this->openAgreementId) {
                return $agreement;
            }
        }

        return null;
    }

    /**
     * Resolve current optional agreement data before inverting its preference state.
     */
    private function optionalAgreement(User $user, int $agreementVersionId): ?AgreementPreferenceItemData
    {
        foreach ($this->preferenceReader->currentOptionalForUser($user) as $agreement) {
            if ($agreement->agreementVersionId === $agreementVersionId) {
                return $agreement;
            }
        }

        return null;
    }
}
