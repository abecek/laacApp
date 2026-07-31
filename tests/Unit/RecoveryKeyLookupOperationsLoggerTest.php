<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Account\RecoveryKeyLookupOperationsLogger;
use App\Support\Correlation\CorrelationContext;
use Illuminate\Log\LogManager;
use Mockery;
use Mockery\MockInterface;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class RecoveryKeyLookupOperationsLoggerTest extends TestCase
{
    public function test_integrity_warning_contains_no_key_digest_hash_or_pepper_material(): void
    {
        $rawKey = 'RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF';
        $digest = str_repeat('a', 64);
        $bcryptHash = '$2y$04$example';
        $pepper = 'deployment-secret-pepper';
        /** @var LoggerInterface&MockInterface $logger */
        $logger = Mockery::mock(LoggerInterface::class);
        /** @var Mockery\Expectation $warningExpectation */
        $warningExpectation = $logger->shouldReceive('warning');
        $warningExpectation
            ->once()
            ->with(
                'Recovery-key HMAC matched but bcrypt verification failed.',
                Mockery::on(static function (array $context) use ($rawKey, $digest, $bcryptHash, $pepper): bool {
                    $encodedContext = json_encode($context);

                    return is_string($encodedContext)
                        && $context['record_type'] === 'user'
                        && $context['record_id'] === 42
                        && $context['correlation_id'] === 'test-correlation-id'
                        && ! str_contains($encodedContext, $rawKey)
                        && ! str_contains($encodedContext, $digest)
                        && ! str_contains($encodedContext, $bcryptHash)
                        && ! str_contains($encodedContext, $pepper);
                }),
            );

        /** @var LogManager&MockInterface $logManager */
        $logManager = Mockery::mock(LogManager::class);
        /** @var Mockery\Expectation $channelExpectation */
        $channelExpectation = $logManager->shouldReceive('channel');
        $channelExpectation
            ->once()
            ->with('security_operations')
            ->andReturn($logger);
        $correlationContext = new CorrelationContext;
        $correlationContext->setCorrelationId('test-correlation-id');

        (new RecoveryKeyLookupOperationsLogger($logManager, $correlationContext))->bcryptMismatch('user', 42);

        $this->addToAssertionCount(1);
    }
}
