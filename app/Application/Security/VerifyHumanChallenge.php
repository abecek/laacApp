<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Security\Data\HumanChallengeVerificationData;
use App\Application\Security\Exceptions\HumanChallengeRejectedException;
use App\Application\Security\Exceptions\HumanChallengeUnavailableException;
use App\Domain\Security\HumanChallengeProvider;
use App\Domain\Security\HumanChallengePurpose;
use App\Domain\Security\HumanChallengeVerifierInterface;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class VerifyHumanChallenge
{
    public function __construct(
        private readonly HumanChallengeConfiguration $configuration,
        private readonly HumanChallengePurposeConfiguration $purposeConfiguration,
        private readonly HumanChallengeVerifierInterface $verifier,
        private readonly HumanChallengeOperationsLogger $logger,
    ) {}

    /**
     * Enforce the selected provider while preserving disabled and future CAPTCHA modes.
     *
     * @throws ValidationException
     */
    public function verify(?string $token, HumanChallengePurpose $purpose): void
    {
        if (
            ! $this->purposeConfiguration->protects($purpose)
            || $this->configuration->provider() !== HumanChallengeProvider::Turnstile
        ) {
            return;
        }

        if ($token === null || trim($token) === '' || strlen($token) > 2048) {
            throw ValidationException::withMessages([
                'humanChallengeToken' => 'Please complete the human verification challenge.',
            ]);
        }

        try {
            $this->verifier->verify(new HumanChallengeVerificationData(trim($token), $purpose));
        } catch (HumanChallengeRejectedException $exception) {
            $this->logger->rejected(
                $purpose,
                $exception->errorCodes,
                $exception->responseAction,
                $exception->responseHostname,
            );

            throw ValidationException::withMessages([
                'humanChallengeToken' => 'Human verification failed or expired. Please try again.',
            ]);
        } catch (HumanChallengeUnavailableException $exception) {
            $this->logger->unavailable($purpose, $exception);

            throw ValidationException::withMessages([
                'humanChallengeToken' => 'Human verification is temporarily unavailable. Please try again later.',
            ]);
        }
    }
}
