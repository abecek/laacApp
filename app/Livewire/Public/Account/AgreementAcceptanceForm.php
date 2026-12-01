<?php

declare(strict_types=1);

namespace App\Livewire\Public\Account;

use App\Application\Consent\AcceptRequiredAgreements;
use App\Application\Consent\Data\RequiredAgreementData;
use App\Application\Consent\RequiredAgreementResolver;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class AgreementAcceptanceForm extends Component
{
    /**
     * @var list<int>
     */
    public array $viewedAgreementIds = [];

    /**
     * @var list<int>
     */
    public array $acceptedAgreementIds = [];

    public ?int $openAgreementId = null;

    private RequiredAgreementResolver $agreementResolver;

    /**
     * Resolve agreement state without serializing application services into Livewire state.
     */
    public function boot(RequiredAgreementResolver $agreementResolver): void
    {
        $this->agreementResolver = $agreementResolver;
    }

    /**
     * Render missing required agreements and available optional agreements for the current account user.
     */
    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('livewire.public.account.agreement-acceptance-form', [
            'missingRequiredAgreements' => $this->agreementResolver->missingForUser($user),
            'optionalAgreements' => $this->agreementResolver->missingOptionalForUser($user),
            'openAgreement' => $this->openAgreement($user),
        ]);
    }

    /**
     * Mark an agreement version as viewed and open the modal containing its current body text.
     */
    public function openAgreementModal(int $agreementVersionId): void
    {
        if (! in_array($agreementVersionId, $this->viewedAgreementIds, true)) {
            $this->viewedAgreementIds[] = $agreementVersionId;
        }

        $this->openAgreementId = $agreementVersionId;
    }

    /**
     * Close the agreement modal without changing the acceptance checkbox state.
     */
    public function closeAgreementModal(): void
    {
        $this->openAgreementId = null;
    }

    /**
     * Persist server-selected missing required versions and any accepted current optional versions.
     */
    public function accept(AcceptRequiredAgreements $agreementAccepter): void
    {
        /** @var User $user */
        $user = auth()->user();

        $agreementAccepter->acceptMissingForUser(
            $user,
            $this->viewedAgreementIds,
            $this->acceptedAgreementIds,
            request()->ip(),
            request()->userAgent(),
        );

        $this->viewedAgreementIds = [];
        $this->acceptedAgreementIds = [];
        $this->openAgreementId = null;

        session()->flash('status', __('Required agreements accepted.'));

        $this->redirectRoute('account.dashboard', navigate: false);
    }

    /**
     * Resolve the opened agreement from server-side current agreement lists.
     */
    private function openAgreement(User $user): ?RequiredAgreementData
    {
        if ($this->openAgreementId === null) {
            return null;
        }

        $currentAgreements = [
            ...$this->agreementResolver->missingForUser($user),
            ...$this->agreementResolver->missingOptionalForUser($user),
        ];

        foreach ($currentAgreements as $agreement) {
            if ($agreement->agreementVersionId === $this->openAgreementId) {
                return $agreement;
            }
        }

        return null;
    }
}
