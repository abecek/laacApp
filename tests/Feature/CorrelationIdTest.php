<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Correlation\CorrelationContext;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CorrelationIdTest extends TestCase
{
    public function test_correlation_id_is_available_during_request_lifecycle(): void
    {
        Route::middleware('web')->get('/correlation-test', static function (CorrelationContext $correlationContext): string {
            return $correlationContext->correlationId() ?? '';
        });

        $response = $this->get('/correlation-test');

        $response->assertOk();
        $response->assertHeader('X-Correlation-Id');
        $this->assertSame($response->headers->get('X-Correlation-Id'), $response->getContent());
    }

    public function test_valid_correlation_id_header_is_reused(): void
    {
        Route::middleware('web')->get('/correlation-header-test', static function (CorrelationContext $correlationContext): string {
            return $correlationContext->correlationId() ?? '';
        });

        $correlationId = 'manual-correlation-id-123';

        $response = $this->withHeader('X-Correlation-Id', $correlationId)->get('/correlation-header-test');

        $response->assertOk();
        $response->assertHeader('X-Correlation-Id', $correlationId);
        $this->assertSame($correlationId, $response->getContent());
    }

    public function test_invalid_correlation_id_header_is_replaced(): void
    {
        Route::middleware('web')->get('/correlation-invalid-header-test', static function (CorrelationContext $correlationContext): string {
            return $correlationContext->correlationId() ?? '';
        });

        $response = $this->withHeader('X-Correlation-Id', '../invalid value')->get('/correlation-invalid-header-test');

        $response->assertOk();
        $response->assertHeader('X-Correlation-Id');
        $this->assertNotSame('../invalid value', $response->headers->get('X-Correlation-Id'));
        $this->assertSame($response->headers->get('X-Correlation-Id'), $response->getContent());
    }
}
