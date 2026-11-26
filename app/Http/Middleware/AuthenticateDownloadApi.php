<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Downloads\DownloadApiTokens;
use App\Application\Downloads\DownloadConfiguration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class AuthenticateDownloadApi
{
    public function __construct(private DownloadConfiguration $configuration, private DownloadApiTokens $tokens) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->configuration->isApiAuthenticationEnabled()) {
            return $next($request);
        }

        $authorization = $request->headers->get('Authorization', '');
        $resourceKey = preg_match('/^(?i:Bearer) (laac_dl_[0-9a-f]{64})$/D', $authorization, $matches) === 1
            ? $this->tokens->getResourceKey($matches[1])
            : null;
        if ($resourceKey === null) {
            return response()->json(['error' => 'unauthorized'], 401, [
                'WWW-Authenticate' => 'Bearer realm="Downloads API"',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        if ($request->route('resourceKey') !== $resourceKey) {
            return response()->json(['error' => 'forbidden'], 403, ['Cache-Control' => 'private, no-store']);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setVary('Authorization', replace: false);

        return $response;
    }
}
