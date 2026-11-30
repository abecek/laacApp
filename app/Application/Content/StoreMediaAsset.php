<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Application\Media\Rules\MaxUploadSize;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Content\MediaAsset;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class StoreMediaAsset
{
    public function __construct(
        private ValidatorFactory $validator,
        private ContentMediaConfiguration $configuration,
        private MediaImageProcessor $processor,
        private FilesystemFactory $filesystems,
        private DatabaseManager $database,
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $activity,
        private ContentOperationsLogger $logger,
    ) {}

    /**
     * Persist one sanitized editorial image and its thumbnail on the configured Laravel filesystem disk.
     *
     * @param  array<int, mixed>  $albumIds
     *
     * @throws Throwable
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function store(
        AdminUser $actor,
        UploadedFile $upload,
        ?string $displayName = null,
        array $albumIds = [],
        bool $galleryOnly = false,
    ): MediaAsset {
        abort_unless($this->permissions->can($actor, AdminPermissionKey::ContentMediaUpload), 403);
        $validated = $this->validateInput($upload, $displayName, $albumIds);
        $processed = $this->processor->process($upload);
        $uuid = (string) Str::orderedUuid();
        $diskName = $galleryOnly ? 'local' : $this->configuration->disk();
        $directory = $galleryOnly ? 'gallery/media' : $this->configuration->directory();
        $visibility = $galleryOnly ? 'private' : 'public';
        $originalPath = "{$directory}/originals/{$uuid}.{$processed->extension}";
        $thumbnailPath = "{$directory}/variants/{$uuid}/thumbnail.{$processed->extension}";
        $disk = $this->filesystems->disk($diskName);
        $storedPaths = [];

        try {
            if (! $disk->put($originalPath, $processed->originalContents, ['visibility' => $visibility])) {
                throw new RuntimeException('The media original could not be stored.');
            }
            $storedPaths[] = $originalPath;

            if (! $disk->put($thumbnailPath, $processed->thumbnailContents, ['visibility' => $visibility])) {
                throw new RuntimeException('The media thumbnail could not be stored.');
            }
            $storedPaths[] = $thumbnailPath;

            /** @var MediaAsset $asset */
            $asset = $this->database->connection('app')->transaction(function () use (
                $actor,
                $validated,
                $processed,
                $uuid,
                $diskName,
                $originalPath,
                $thumbnailPath,
                $galleryOnly,
            ): MediaAsset {
                $asset = new MediaAsset;
                $asset->forceFill([
                    'uuid' => $uuid,
                    'display_name' => $this->nullableString($validated['display_name'] ?? null),
                    'disk' => $diskName,
                    'gallery_only' => $galleryOnly,
                    'path' => $originalPath,
                    'mime_type' => $processed->mimeType,
                    'extension' => $processed->extension,
                    'size_bytes' => strlen($processed->originalContents),
                    'width' => $processed->width,
                    'height' => $processed->height,
                    'checksum_sha256' => hash('sha256', $processed->originalContents),
                    'uploaded_by_admin_user_id' => $actor->getKey(),
                ])->save();
                $asset->variants()->create([
                    'key' => 'thumbnail',
                    'disk' => $diskName,
                    'path' => $thumbnailPath,
                    'mime_type' => $processed->mimeType,
                    'extension' => $processed->extension,
                    'size_bytes' => strlen($processed->thumbnailContents),
                    'width' => $processed->thumbnailWidth,
                    'height' => $processed->thumbnailHeight,
                    'checksum_sha256' => hash('sha256', $processed->thumbnailContents),
                ]);
                $asset->albums()->sync($validated['album_ids']);

                return $asset->fresh(['albums', 'variants']) ?? $asset;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $storedPath) {
                $disk->delete($storedPath);
            }
            $this->logger->mediaAssetStorageFailed($diskName, $exception);

            throw $exception;
        }

        $this->activity->record(
            $actor,
            AdminUserActivityType::MediaAssetUploaded,
            'media_asset',
            $asset->getKey(),
            [
                'media_mime_type' => $asset->mime_type,
                'media_width' => $asset->width,
                'media_height' => $asset->height,
                'media_size_bytes' => $asset->size_bytes,
                'album_count' => count($validated['album_ids']),
            ],
        );

        return $asset;
    }

    /**
     * @param  array<int, mixed>  $albumIds
     * @return array<string, mixed>
     */
    private function validateInput(UploadedFile $upload, ?string $displayName, array $albumIds): array
    {
        return $this->validator->make([
            'upload' => $upload,
            'display_name' => $displayName,
            'album_ids' => $albumIds,
        ], [
            'upload' => [
                'required',
                'file',
                new MaxUploadSize($this->configuration->maxFileSizeBytes()),
                'mimetypes:'.implode(',', $this->configuration->acceptedMimeTypes()),
            ],
            'display_name' => ['nullable', 'string', 'max:255'],
            'album_ids' => ['array'],
            'album_ids.*' => ['integer', 'distinct', Rule::exists('app.media_albums', 'id')],
        ])->validate();
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
