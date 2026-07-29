<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class TrustedProxyResolutionTest extends TestCase
{
    public function test_forwarded_metadata_is_used_only_when_the_immediate_proxy_is_trusted(): void
    {
        config()->set('http-security.trusted_proxies', ['10.0.0.0/8']);

        $trustedRequest = $this->forwardedRequest('10.20.30.40');
        $untrustedRequest = $this->forwardedRequest('192.0.2.15');

        app(TrustConfiguredProxies::class)->handle($trustedRequest, static fn (): Response => new Response);
        app(TrustConfiguredProxies::class)->handle($untrustedRequest, static fn (): Response => new Response);

        $this->assertSame('198.51.100.25', $trustedRequest->ip());
        $this->assertTrue($trustedRequest->isSecure());
        $this->assertSame('192.0.2.15', $untrustedRequest->ip());
        $this->assertFalse($untrustedRequest->isSecure());
    }

    /**
     * Create a request carrying attacker-controlled forwarding metadata from a selected immediate peer.
     */
    private function forwardedRequest(string $remoteAddress): Request
    {
        return Request::create(
            uri: 'http://laac.test/request-origin',
            server: [
                'REMOTE_ADDR' => $remoteAddress,
                'HTTP_X_FORWARDED_FOR' => '198.51.100.25',
                'HTTP_X_FORWARDED_HOST' => 'laac.test',
                'HTTP_X_FORWARDED_PORT' => '443',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ],
        );
    }
}
