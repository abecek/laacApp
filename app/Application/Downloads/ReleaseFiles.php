<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Models\Downloads\DownloadRelease;
use App\Models\Downloads\DownloadResource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ReleaseFiles
{
    /**
     * Return a generated path in the private release directory.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function getPath(string $key, bool $temporary = false): string
    {
        $root = config('downloads.root');
        if (! is_string($root) || ! str_starts_with($root, '/') || ! Str::isUuid($key)
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $root) === 1 || rtrim($root, '/') === '') {
            throw new RuntimeException('Invalid local downloads storage path or file key.');
        }

        $directory = rtrim($root, '/').($temporary ? '/incoming' : '/objects');
        $this->assertPrivateDirectory($directory);

        return $directory.'/'.$key;
    }

    /** Return the intact-size object for a verified release, with diagnostics for lost objects. */
    public function getAvailablePath(DownloadRelease $release): ?string
    {
        if ($release->file_key === null || $release->file_name === null || $release->sha256 === null) {
            return null;
        }

        $path = $this->getPath($release->file_key);
        clearstatcache(true, $path);
        if (is_file($path) && is_readable($path) && filesize($path) === $release->size_bytes) {
            return $path;
        }

        Log::warning('Download release file unavailable.', [
            'resource_key' => DownloadResource::query()->whereKey($release->download_resource_id)->value('key'),
            'release_id' => $release->id,
        ]);

        return null;
    }

    /** Resolve existing parent directories to reject paths or symlinks into the web root. */
    private function assertPrivateDirectory(string $directory): void
    {
        $ancestor = $directory;
        while (! is_dir($ancestor)) {
            $ancestor = dirname($ancestor);
        }
        $resolved = realpath($ancestor);
        if ($resolved === false) {
            throw new RuntimeException('Unable to resolve the private downloads directory.');
        }

        $resolved .= substr($directory, strlen($ancestor));
        $publicDirectories = [public_path(), storage_path('app/public'), ...config('filesystems.links', [])];
        foreach ($publicDirectories as $publicDirectory) {
            $webRoot = realpath($publicDirectory) ?: $publicDirectory;
            if (str_starts_with(rtrim($resolved, '/').'/', rtrim($webRoot, '/').'/')) {
                throw new RuntimeException('The downloads directory must be outside public storage.');
            }
        }
    }
}
