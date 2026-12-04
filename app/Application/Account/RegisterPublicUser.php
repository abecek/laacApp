<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Account\Data\RegisterPublicUserData;
use App\Application\Account\Events\PublicUserRegistered;
use App\Application\Auth\PublicPhoneNumberNormalizer;
use App\Application\Auth\Validation\PublicUserRegistrationValidator;
use App\Application\Consent\AcceptRequiredAgreements;
use App\Application\GameAccount\Exceptions\AccountMakerSetupException;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\ProvisionGameAccountForUser;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountFailureCategory;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
class RegisterPublicUser
{
    /**
     * Coordinate app-user registration while keeping validation, hashing, and TFS provisioning separate.
     */
    public function __construct(
        private readonly PublicUserRegistrationValidator $validator,
        private readonly ProvisionGameAccountForUser $gameAccounts,
        private readonly Hasher $hasher,
        private readonly DatabaseManager $databaseManager,
        private readonly Dispatcher $events,
        private readonly AccountActivityLogger $accountLogger,
        private readonly AcceptRequiredAgreements $agreementAccepter,
        private readonly PublicPhoneNumberNormalizer $phoneNormalizer,
    ) {}

    /**
     * Create a pending public user in the app database without writing directly to the game database.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function register(array $input): User
    {
        $validatedInput = $this->validator->validate($input);
        $this->agreementAccepter->assertCurrentRequiredViewedAndAccepted(
            $this->agreementVersionIdsFromInput($validatedInput, 'viewed_agreement_versions'),
            $this->agreementVersionIdsFromInput($validatedInput, 'accepted_agreement_versions'),
        );

        $registrationData = $this->registrationDataFromValidatedInput($validatedInput);
        try {
            $gameRegistration = $this->gameAccounts->provision(
                $registrationData->nickname,
                $registrationData->email,
                $registrationData->plainPassword,
            );
        } catch (GameAccountOperationException $exception) {
            if ($exception instanceof AccountMakerSetupException) {
                report($exception);
            }
            if ($exception->failureCategory === GameAccountFailureCategory::AccountNameTaken) {
                throw ValidationException::withMessages([
                    'nickname' => 'This account name is already used by the game server.',
                ]);
            }

            if ($exception->failureCategory === GameAccountFailureCategory::EmailConflict) {
                throw ValidationException::withMessages([
                    'email' => 'This email address is already used by the game server.',
                ]);
            }

            if ($exception->failureCategory === GameAccountFailureCategory::ExternalAccountAlreadyLinked) {
                throw ValidationException::withMessages([
                    'nickname' => 'This game account is already linked to a LAAC identity.',
                ]);
            }

            if ($exception->failureCategory === GameAccountFailureCategory::OperationInProgress) {
                throw ValidationException::withMessages([
                    'nickname' => 'An identical registration is already being processed. Try again shortly.',
                ]);
            }

            throw ValidationException::withMessages([
                'registration' => 'Account creation is temporarily unavailable. Please try again later.',
            ]);
        }

        /** @var User $user */
        $user = $this->databaseManager->connection('app')->transaction(
            function () use ($registrationData, $validatedInput, $gameRegistration): User {
                $user = User::query()->create([
                    'nickname' => $registrationData->nickname,
                    'email' => $registrationData->email,
                    'password' => $this->hasher->make($registrationData->plainPassword),
                    'status' => PublicUserStatus::PendingEmailVerification,
                    'country_code' => $registrationData->countryCode,
                    'gender' => $registrationData->gender,
                    'phone_country_code' => $registrationData->phoneCountryCode,
                    'phone_number' => $registrationData->phoneNumber,
                    'phone_e164' => $registrationData->phoneE164,
                ]);

                $this->gameAccounts->complete($gameRegistration, $user);
                $this->agreementAccepter->acceptCurrentForRegistration(
                    $user,
                    $this->agreementVersionIdsFromInput($validatedInput, 'viewed_agreement_versions'),
                    $this->agreementVersionIdsFromInput($validatedInput, 'accepted_agreement_versions'),
                    null,
                    null,
                );

                return $user;
            },
        );

        $this->accountLogger->publicUserRegistered($user);
        $this->events->dispatch(new PublicUserRegistered($user));

        return $user;
    }

    /**
     * Normalize validator array keys into a typed DTO used by the registration workflow.
     *
     * @param  array<string, mixed>  $validatedInput
     */
    private function registrationDataFromValidatedInput(array $validatedInput): RegisterPublicUserData
    {
        $phone = $this->phoneNormalizer->normalize(
            is_string($validatedInput['phone_country_code'] ?? null)
                ? $validatedInput['phone_country_code']
                : null,
            is_string($validatedInput['phone_number'] ?? null)
                ? $validatedInput['phone_number']
                : null,
        );

        return new RegisterPublicUserData(
            (string) $validatedInput['nickname'],
            (string) $validatedInput['email'],
            (string) $validatedInput['password'],
            (string) $validatedInput['country_code'],
            (string) $validatedInput['gender'],
            $phone === null ? null : (string) $validatedInput['phone_country_code'],
            $phone?->displayNumber,
            $phone?->e164,
        );
    }

    /**
     * Read agreement version IDs from validated input without trusting them as persistence targets.
     *
     * @param  array<string, mixed>  $validatedInput
     * @return list<int>
     */
    private function agreementVersionIdsFromInput(array $validatedInput, string $inputKey): array
    {
        $agreementVersionIds = $validatedInput[$inputKey] ?? [];

        if (! is_array($agreementVersionIds)) {
            return [];
        }

        return array_map(
            static fn (mixed $agreementVersionId): int => (int) $agreementVersionId,
            $agreementVersionIds,
        );
    }
}
