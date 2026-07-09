<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Support\Data\StoredSupportAttachmentData;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class StoreSupportAttachments
{
    public function __construct(
        private readonly FilesystemFactory $filesystemFactory,
        private readonly SupportConfiguration $supportConfig,
    ) {}

    /**
     * Persist uploaded support screenshots into private storage and return metadata for database rows.
     *
     * @param  list<UploadedFile>  $attachmentFiles
     * @return list<StoredSupportAttachmentData>
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function storeForTicket(int $ticketId, array $attachmentFiles): array
    {
        $storedFiles = [];
        $disk = $this->filesystemFactory->disk($this->supportConfig->attachmentDisk());
        $directory = sprintf('%s/%d', $this->supportConfig->attachmentDirectory(), $ticketId);

        foreach ($attachmentFiles as $attachmentFile) {
            $extension = $attachmentFile->guessExtension() ?: $attachmentFile->extension() ?: 'bin';
            $path = $disk->putFileAs($directory, $attachmentFile, Str::ulid().'.'.$extension);

            if (! is_string($path) || $path === '') {
                continue;
            }

            $storedFiles[] = new StoredSupportAttachmentData(
                path: $path,
                originalName: $attachmentFile->getClientOriginalName(),
                mimeType: $attachmentFile->getMimeType() ?: $attachmentFile->getClientMimeType(),
                sizeBytes: $attachmentFile->getSize(),
            );
        }

        return $storedFiles;
    }

    /**
     * Best-effort cleanup keeps failed ticket creation attempts from leaving private orphan files behind.
     *
     * @param  list<StoredSupportAttachmentData>  $storedFiles
     */
    public function deleteStoredFiles(array $storedFiles): void
    {
        $disk = $this->filesystemFactory->disk($this->supportConfig->attachmentDisk());

        foreach ($storedFiles as $storedFile) {
            $disk->delete($storedFile->path);
        }
    }
}
