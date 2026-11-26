<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use ErrorException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class DeleteResourceFiles
{
    private const string REMOVAL_FAILED = 'An uploaded file could not be removed and remains queued for cleanup.';

    public function __construct(private ReleaseFiles $files) {}

    /**
     * Remove files after database deletion and retain tracking for files that still need cleanup.
     *
     * @param  array<string, string|null>  $uploads
     * @param  list<string>  $releaseFileKeys
     * @return list<string>
     */
    public function remove(array $uploads, array $releaseFileKeys): array
    {
        $objects = array_fill_keys($releaseFileKeys, true);
        foreach ($uploads as $id => $completedAt) {
            $objects[$id] = ($objects[$id] ?? false) || $completedAt !== null;
        }

        $warnings = [];
        $cleanedUploads = [];
        foreach ($objects as $id => $expected) {
            $isTracked = array_key_exists($id, $uploads);
            $temporaryWarning = $isTracked ? $this->removeFile($id, temporary: true, expected: false) : null;
            $objectWarning = $this->removeFile($id, temporary: false, expected: $expected);
            $warnings[] = $temporaryWarning;
            $warnings[] = $objectWarning;
            if ($isTracked && $temporaryWarning !== self::REMOVAL_FAILED && $objectWarning !== self::REMOVAL_FAILED) {
                $cleanedUploads[] = $id;
            }
        }
        $warnings[] = $this->discardCleanedUploads($cleanedUploads);

        return array_values(array_unique(array_filter($warnings, 'is_string')));
    }

    /** @SuppressWarnings("PHPMD.BooleanArgumentFlag") */
    private function removeFile(string $id, bool $temporary, bool $expected): ?string
    {
        try {
            $path = $this->files->getPath($id, $temporary);
            clearstatcache(true, $path);
            if (! is_file($path) && ! is_link($path)) {
                return $expected ? 'An uploaded package was already missing from storage.' : null;
            }
            if (! unlink($path)) {
                throw new RuntimeException('Unable to remove a downloads object.');
            }
        } catch (RuntimeException|ErrorException $exception) {
            report($exception);

            return self::REMOVAL_FAILED;
        }

        return null;
    }

    /** @param list<string> $ids */
    private function discardCleanedUploads(array $ids): ?string
    {
        try {
            foreach (array_chunk($ids, 100) as $chunk) {
                DB::connection('app')->table('download_uploads')->whereNull('release_id')->whereIn('id', $chunk)->delete();
            }
        } catch (QueryException $exception) {
            report($exception);

            return 'Files were removed. Detached upload records remain queued for cleanup.';
        }

        return null;
    }
}
