<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Security\Data\HumanChallengeVerificationData;
use App\Application\Security\Exceptions\HumanChallengeRejectedException;
use App\Application\Security\Exceptions\HumanChallengeUnavailableException;
use App\Application\Security\HumanChallengeConfiguration;
use App\Domain\Security\HumanChallengeVerifierInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class CloudflareTurnstileVerifier implements HumanChallengeVerifierInterface
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly HumanChallengeConfiguration $configuration,
    ) {}

    /**
     * @SuppressWarnings("PHPMD.CyclomaticComplexity")
     */
    public function verify(HumanChallengeVerificationData $data): void
    {
        try {
            $this->configuration->ensureTurnstileIsConfigured();
        } catch (InvalidArgumentException $exception) {
            throw new HumanChallengeUnavailableException('Turnstile is not configured.', previous: $exception);
        }

        try {
            $response = $this->http
                ->asForm()
                ->connectTimeout($this->configuration->connectTimeoutSeconds())
                ->timeout($this->configuration->timeoutSeconds())
                ->post($this->configuration->siteverifyUrl(), [
                    'secret' => $this->configuration->secretKey(),
                    'response' => $data->token,
                    'idempotency_key' => (string) Str::uuid(),
                ]);
        } catch (ConnectionException $exception) {
            throw new HumanChallengeUnavailableException('Turnstile connection failed.', previous: $exception);
        } catch (Throwable $exception) {
            throw new HumanChallengeUnavailableException('Turnstile request failed.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new HumanChallengeUnavailableException('Turnstile returned an unsuccessful HTTP response.');
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new HumanChallengeUnavailableException('Turnstile returned an invalid response.');
        }

        $action = is_string($payload['action'] ?? null) ? $payload['action'] : null;
        $hostname = is_string($payload['hostname'] ?? null) ? strtolower($payload['hostname']) : null;
        $errorCodes = $this->errorCodes($payload['error-codes'] ?? []);
        $accepted = $this->responseIsAccepted($payload, $data, $action, $hostname);

        if (! $accepted) {
            throw new HumanChallengeRejectedException($errorCodes, $action, $hostname);
        }
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function responseIsAccepted(
        array $payload,
        HumanChallengeVerificationData $data,
        ?string $action,
        ?string $hostname,
    ): bool {
        if (($payload['success'] ?? false) !== true) {
            return false;
        }

        if ($this->configuration->testingEnabled()) {
            $metadata = $payload['metadata'] ?? null;

            return is_array($metadata) && ($metadata['result_with_testing_key'] ?? false) === true;
        }

        return hash_equals($data->purpose->value, (string) $action)
            && $hostname !== null
            && in_array($hostname, $this->configuration->allowedHostnames(), true);
    }

    /**
     * @return list<string>
     */
    private function errorCodes(mixed $errorCodes): array
    {
        if (! is_array($errorCodes)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $errorCode): ?string => is_string($errorCode) ? $errorCode : null,
            $errorCodes,
        )));
    }
}
