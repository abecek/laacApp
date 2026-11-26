<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\Downloads\ReleaseCatalog;
use App\Application\Downloads\ReleaseTransfer;
use App\Models\Downloads\DownloadRelease;
use App\Models\Downloads\DownloadResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class DownloadReleaseController
{
    public function __construct(
        private ReleaseCatalog $catalog,
        private ReleaseTransfer $transfer,
    ) {}

    /** Return the current metadata representation after checking its current availability. */
    public function latest(Request $request, string $resourceKey): JsonResponse
    {
        return $this->metadata($request, $resourceKey, null);
    }

    /** Return metadata for a currently accessible version. */
    public function version(Request $request, string $resourceKey, string $version): JsonResponse
    {
        return $this->metadata($request, $resourceKey, $version);
    }

    /** Authorize every public transfer, including range and conditional requests. */
    public function file(string $resourceKey, string $version): Response
    {
        [, $release] = $this->resolve($resourceKey, $version);
        if ($release === null) {
            abort(404);
        }

        return $this->transfer->send($release);
    }

    private function metadata(Request $request, string $resourceKey, ?string $version): JsonResponse
    {
        [$resource, $release] = $this->resolve($resourceKey, $version);
        if ($resource === null || $release === null) {
            return response()->json(['error' => 'not_found'], 404, ['Cache-Control' => 'no-store']);
        }
        if (! $this->transfer->isReady($release)) {
            return response()->json(['error' => 'file_unavailable'], 503, ['Cache-Control' => 'no-store']);
        }

        $response = response()->json([
            'resource_key' => $resource->key,
            'release_id' => $release->id,
            'version' => $release->version,
            'published_at' => CarbonImmutable::parse($release->getRawOriginal('published_at'), 'UTC')
                ->format('Y-m-d\TH:i:s\Z'),
            'download_url' => route('downloads.file', [
                'resourceKey' => $resource->key,
                'version' => $release->version,
            ]),
            'file_name' => $release->file_name,
            'size_bytes' => $release->size_bytes,
            'sha256' => $release->sha256,
            'release_notes' => $release->notes,
        ], 200, ['Cache-Control' => 'public, no-cache, must-revalidate']);
        $response->setEtag(hash('sha256', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }

    /** @return array{DownloadResource|null, DownloadRelease|null} */
    private function resolve(string $key, ?string $version): array
    {
        $resource = DownloadResource::query()->where('key', $key)->first();
        if ($resource === null || $resource->key !== $key) {
            return [null, null];
        }
        $published = $this->catalog->getPublished($resource, CarbonImmutable::now('UTC'));

        return [$resource, $version === null
            ? $this->catalog->getCurrent($resource, $published)
            : $this->catalog->getVersion($resource, $published, $version)];
    }
}
