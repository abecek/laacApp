<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor;

use App\Application\Content\ContentMediaConfiguration;
use Filament\Forms\Components\RichEditor;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

final class MediaRichEditor extends RichEditor
{
    public function getUploadedFileAttachment(
        TemporaryUploadedFile|string|null $attachment = null,
    ): ?TemporaryUploadedFile {
        $file = parent::getUploadedFileAttachment($attachment);

        return $file !== null && $file->getSize() <= app(ContentMediaConfiguration::class)->maxFileSizeBytes()
            ? $file
            : null;
    }
}
