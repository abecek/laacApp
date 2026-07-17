<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Account;

use App\Application\Consent\AcceptRequiredAgreements;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\User;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PublicAccountAgreementAcceptController extends Controller
{
    /**
     * Validate and persist required agreement acceptances for the authenticated user.
     */
    public function __invoke(
        Request $request,
        ValidationFactory $validationFactory,
        AcceptRequiredAgreements $agreementAccepter,
    ): RedirectResponse {
        $validatedInput = $validationFactory->make($request->all(), [
            'viewed_agreement_versions' => ['array'],
            'viewed_agreement_versions.*' => ['integer'],
            'accepted_agreement_versions' => ['array'],
            'accepted_agreement_versions.*' => ['integer'],
        ])->validate();

        /** @var User $user */
        $user = $request->user();

        /** @var array<int, mixed> $viewedVersionIds */
        $viewedVersionIds = $validatedInput['viewed_agreement_versions'] ?? [];

        /** @var array<int, mixed> $acceptedVersionIds */
        $acceptedVersionIds = $validatedInput['accepted_agreement_versions'] ?? [];

        $agreementAccepter->acceptMissingForUser(
            $user,
            $viewedVersionIds,
            $acceptedVersionIds,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->to(public_route('account.dashboard'))
            ->with('status', 'Required agreements accepted.');
    }
}
