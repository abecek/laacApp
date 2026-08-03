<?php

declare(strict_types=1);

namespace App\Application\GameDatabase;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\GameDatabase\Data\GameDatabaseTestResult;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\GameDatabase\GameDatabaseFailureCategory;
use App\Domain\GameDatabase\GameDatabaseTestStatus;
use App\Domain\GameDatabase\GameDatabaseTransport;
use App\Models\AdminUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use InvalidArgumentException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
class RunAdminGameDatabaseDiagnostic
{
    public function __construct(
        private readonly TestGameDatabaseSshTunnel $tunnelTest,
        private readonly TestGameDatabaseConnection $databaseTest,
        private readonly GameDatabaseConnectionConfiguration $configuration,
        private readonly RateLimiter $rateLimiter,
        private readonly RecordAdminUserActivity $activity,
    ) {}

    /**
     * Run the SSH-forward probe for a super admin and audit the sanitized outcome.
     */
    public function testSshTunnel(AdminUser $actor): GameDatabaseTestResult
    {
        return $this->run(
            $actor,
            'ssh_tunnel',
            AdminUserActivityType::GameDatabaseSshTunnelTested,
            fn (): GameDatabaseTestResult => $this->tunnelTest->test(),
        );
    }

    /**
     * Run the authenticated database probe for a super admin and audit the sanitized outcome.
     */
    public function testDatabaseConnection(AdminUser $actor): GameDatabaseTestResult
    {
        return $this->run(
            $actor,
            'database_connection',
            AdminUserActivityType::GameDatabaseConnectionTested,
            fn (): GameDatabaseTestResult => $this->databaseTest->test(),
        );
    }

    /**
     * Enforce super-admin authorization and a per-actor cooldown before any outbound diagnostic work.
     *
     * @param  callable(): GameDatabaseTestResult  $diagnostic
     */
    private function run(
        AdminUser $actor,
        string $diagnosticKey,
        AdminUserActivityType $activityType,
        callable $diagnostic,
    ): GameDatabaseTestResult {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a super admin may run game database diagnostics.');
        }

        $rateLimitKey = "admin:{$actor->getKey()}:game-database:{$diagnosticKey}";
        [$maximumAttempts, $decaySeconds] = $this->rateLimits();

        if ($this->rateLimiter->tooManyAttempts($rateLimitKey, $maximumAttempts)) {
            $result = new GameDatabaseTestResult(
                GameDatabaseTestStatus::Failed,
                $this->safeTransport(),
                'Please wait before running this diagnostic again.',
                failureCategory: GameDatabaseFailureCategory::RateLimited,
            );

            return $this->record($actor, $activityType, $result);
        }

        $this->rateLimiter->hit($rateLimitKey, $decaySeconds);

        return $this->record($actor, $activityType, $diagnostic());
    }

    /**
     * Persist only the allowlisted diagnostic summary and return the unchanged safe result.
     */
    private function record(
        AdminUser $actor,
        AdminUserActivityType $activityType,
        GameDatabaseTestResult $result,
    ): GameDatabaseTestResult {
        $this->activity->record($actor, $activityType, context: [
            'result' => $result->status->value,
            'transport' => $result->transport->value,
            'failure_category' => $result->failureCategory?->value,
            'duration_ms' => $result->durationMilliseconds,
        ]);

        return $result;
    }

    /** @return array{int, int} */
    private function rateLimits(): array
    {
        try {
            return [
                $this->configuration->diagnosticMaximumAttempts(),
                $this->configuration->diagnosticDecaySeconds(),
            ];
        } catch (InvalidArgumentException) {
            return [1, 10];
        }
    }

    private function safeTransport(): GameDatabaseTransport
    {
        try {
            return $this->configuration->transport();
        } catch (InvalidArgumentException) {
            return GameDatabaseTransport::Direct;
        }
    }
}
