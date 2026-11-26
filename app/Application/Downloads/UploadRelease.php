<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Downloads\ReleaseStatus;
use App\Models\AdminUser;
use App\Models\Downloads\DownloadRelease;
use App\Models\Downloads\DownloadResource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final readonly class UploadRelease
{
    public function __construct(
        private DownloadConfiguration $configuration,
        private ManageReleases $releases,
        private ReleaseFiles $files,
    ) {}

    /**
     * Create the draft and upload session together so invalid package details leave no new records.
     *
     * @param  array{name: string, size: int|string, version: string, key?: string|null,
     *     resource_name?: string|null, description?: string|null, notes?: string|null}  $data
     * @return array{id: string, resource_id: int}
     *
     * @throws Throwable
     */
    public function startForNewVersion(AdminUser $actor, ?int $resourceId, array $data): array
    {
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);

        return DB::connection('app')->transaction(function () use ($actor, $resourceId, $data): array {
            $resourceId ??= $this->releases->saveResource($actor, null, [
                'key' => $data['key'] ?? null,
                'name' => $data['resource_name'] ?? null,
                'description' => $data['description'] ?? null,
            ])->id;
            $release = $this->releases->saveRelease($actor, $resourceId, null, $data);
            $upload = $this->start($actor, $release->id, $data['name'], (int) $data['size']);

            return ['id' => $upload, 'resource_id' => $resourceId];
        });
    }

    /** Bind a generated upload ID to one draft and operator. */
    public function start(AdminUser $actor, string $releaseId, string $name, int $size): string
    {
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);
        if ($size < 1 || $size > $this->configuration->getMaxFileBytes()) {
            throw ValidationException::withMessages(['size' => 'The package exceeds the configured file limit.']);
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $extensions = ['exe', 'msi', 'bin', 'appimage', 'dmg', 'pkg', 'zip', 'rar', 'tar', 'tgz', 'gz', 'bz2', 'xz'];
        if (! in_array($extension, $extensions, true)
            || preg_match('/^[\pL\pN][\pL\pN ._()+-]{0,178}\.[a-zA-Z0-9]+$/Du', $name) !== 1
            || strlen($name) > 240) {
            throw ValidationException::withMessages(['name' => 'Choose a supported package with a safe filename.']);
        }

        return $this->releases->withLockedRelease($releaseId, function (
            DownloadResource $resource,
            DownloadRelease $release,
        ) use ($actor, $name, $size): string {
            abort_unless($release->status === ReleaseStatus::Draft, 409);
            $id = (string) Str::uuid();
            $now = CarbonImmutable::now('UTC')->toDateTimeString();
            $this->uploads()->insert([
                'id' => $id,
                'release_id' => $release->id,
                'admin_user_id' => $actor->getKey(),
                'file_name' => $name,
                'size_bytes' => $size,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $id;
        });
    }

    /** Append one bounded chunk or return the committed offset when a browser retries a chunk. */
    public function append(AdminUser $actor, string $id, int $offset, UploadedFile $chunk): int
    {
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);
        $id = strtolower($id);
        $size = $chunk->getSize();
        abort_unless($size > 0 && $size <= DownloadConfiguration::CHUNK_BYTES && $offset >= 0, 422);

        return DB::connection('app')->transaction(function () use ($actor, $id, $offset, $chunk, $size): int {
            $upload = $this->lockUpload($actor, $id);
            abort_if($upload->completed_at !== null, 409);
            $path = $this->files->getPath($id, temporary: true);
            clearstatcache(true, $path);
            $current = is_file($path) ? filesize($path) : 0;
            if ($current === false) {
                throw new RuntimeException('Unable to determine the current upload offset.');
            }
            if ($offset !== $current) {
                return $current;
            }
            abort_if($current + $size > min((int) $upload->size_bytes, $this->configuration->getMaxFileBytes()), 422);
            $this->writeChunk($path, $chunk->getPathname(), $current, $size);
            $this->uploads()->where('id', $id)->update(['updated_at' => CarbonImmutable::now('UTC')]);

            return $current + $size;
        });
    }

    /** Attach only a complete, hashed object. A retry after a lost response is idempotent. */
    public function finish(AdminUser $actor, string $id): void
    {
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);
        $id = strtolower($id);
        $releaseId = $this->uploads()->where('id', $id)->where('admin_user_id', $actor->getKey())->value('release_id');
        abort_unless(is_string($releaseId), 404);

        $this->releases->withLockedRelease($releaseId, function (
            DownloadResource $resource,
            DownloadRelease $release,
        ) use ($actor, $id): void {
            $upload = $this->lockUpload($actor, $id);
            if ($upload->completed_at !== null) {
                return;
            }

            abort_unless($release->status === ReleaseStatus::Draft, 409);
            $path = $this->files->getPath($id, temporary: true);
            clearstatcache(true, $path);
            $size = (int) $upload->size_bytes;
            if (! is_file($path) || filesize($path) !== $size) {
                throw ValidationException::withMessages(['chunk' => 'The upload is incomplete. Upload the package again.']);
            }
            if ($size > $this->configuration->getMaxFileBytes()) {
                throw ValidationException::withMessages(['size' => 'The package exceeds the configured file limit.']);
            }
            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                throw new RuntimeException('Unable to hash the uploaded release.');
            }

            $object = $this->files->getPath($id);
            $this->ensureDirectory(dirname($object));
            if (! is_file($object) && ! link($path, $object)) {
                throw new RuntimeException('Unable to commit the uploaded release.');
            }

            $fields = ['file_name', 'size_bytes', 'sha256'];
            $before = $release->only($fields);
            $release->forceFill([
                'file_key' => $id,
                'file_name' => $upload->file_name,
                'size_bytes' => $size,
                'sha256' => $hash,
            ])->save();
            $now = CarbonImmutable::now('UTC');
            $this->uploads()->where('id', $id)->update(['completed_at' => $now, 'updated_at' => $now]);
            $this->releases->record($actor, $resource, $before, $release->only($fields), $release);
        });
    }

    /** Remove expired partial uploads and superseded draft objects under the same lock as writes. */
    public function purgeExpired(): void
    {
        $cutoff = CarbonImmutable::now('UTC')->subDay();
        $this->uploads()->where('updated_at', '<=', $cutoff)->chunkById(100, function ($uploads) use ($cutoff): void {
            foreach ($uploads as $upload) {
                DB::connection('app')->transaction(function () use ($upload, $cutoff): void {
                    $query = $this->uploads()->where('id', $upload->id)->where('updated_at', '<=', $cutoff);
                    if ($query->lockForUpdate()->first() === null) {
                        return;
                    }

                    $this->removeFile($this->files->getPath($upload->id, temporary: true));
                    if (! DownloadRelease::query()->where('file_key', $upload->id)->exists()) {
                        $this->removeFile($this->files->getPath($upload->id));
                        $query->delete();
                    }
                });
            }
        });
    }

    private function uploads(): Builder
    {
        return DB::connection('app')->table('download_uploads');
    }

    private function lockUpload(AdminUser $actor, string $id): stdClass
    {
        $upload = $this->uploads()
            ->where('id', $id)
            ->where('admin_user_id', $actor->getKey())
            ->whereNotNull('release_id')
            ->lockForUpdate()
            ->first();
        abort_if($upload === null, 404);

        return $upload;
    }

    private function writeChunk(string $path, string $source, int $offset, int $size): void
    {
        $this->ensureDirectory(dirname($path));
        $output = fopen($path, 'c+b');
        if ($output === false) {
            throw new RuntimeException('Unable to open the upload.');
        }

        try {
            $input = fopen($source, 'rb');
            if ($input === false) {
                throw new RuntimeException('Unable to read the uploaded chunk.');
            }
            try {
                if (fseek($output, $offset) !== 0 || stream_copy_to_stream($input, $output, $size) !== $size
                    || ! fflush($output)) {
                    throw new RuntimeException('Unable to write the complete chunk.');
                }
            } finally {
                fclose($input);
            }
        } catch (Throwable $exception) {
            ftruncate($output, $offset);
            throw $exception;
        } finally {
            fclose($output);
        }
    }

    private function ensureDirectory(string $path): void
    {
        File::ensureDirectoryExists($path, 0750);
        if (! is_dir($path)) {
            throw new RuntimeException('Unable to create the private downloads directory.');
        }
    }

    private function removeFile(string $path): void
    {
        if (is_file($path) && ! unlink($path)) {
            throw new RuntimeException('Unable to remove an expired downloads object.');
        }
    }
}
