<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Models\Downloads\DownloadRelease;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class ReleaseTransfer
{
    public function __construct(
        private ReleaseFiles $files,
        private DownloadConfiguration $configuration,
    ) {}

    public function isReady(DownloadRelease $release): bool
    {
        return $this->files->getAvailablePath($release) !== null;
    }

    /**
     * Serve an authorized object with its stored filename and a stable strong validator.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function send(DownloadRelease $release, bool $private = false): Response
    {
        $path = $this->files->getAvailablePath($release);
        if ($path === null) {
            return new Response(__('This download is temporarily unavailable.'), 503, [
                'Cache-Control' => 'no-store',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }
        $name = (string) $release->file_name;
        $fallback = preg_replace('/[^A-Za-z0-9 ._()+-]/', '_', Str::ascii($name)) ?: 'download';
        $headers = [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, $fallback),
            'Cache-Control' => $private ? 'private, no-store' : 'public, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
            'ETag' => '"'.$release->sha256.'"',
        ];

        if ($this->configuration->isNginxAccelerationEnabled() && ! $private) {
            $headers['X-Accel-Redirect'] = '/__laac/download-objects/'.$release->file_key;

            return new Response('', 200, $headers);
        }

        return new BinaryFileResponse($path, 200, $headers, false, autoLastModified: false);
    }
}
