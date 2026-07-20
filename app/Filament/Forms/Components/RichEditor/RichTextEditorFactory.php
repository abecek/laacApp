<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor;

use App\Application\Content\ContentMediaConfiguration;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use Filament\Forms\Components\RichEditor;
use Illuminate\Support\Facades\Storage;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class RichTextEditorFactory
{
    /** Build the shared safe editor while requiring callers to choose whether uploads are available. */
    public static function make(string $statePath, string $locale, bool $allowImageUploads): RichEditor
    {
        $mediaConfig = app(ContentMediaConfiguration::class);
        $uploadsEnabled = $allowImageUploads && $mediaConfig->enabled();
        $tools = [EditHtmlSourceAction::tool($locale, $statePath)];
        $imageTools = [];

        if ($uploadsEnabled) {
            array_unshift($tools, EditContentImageAction::tool($locale, $statePath));
            $imageTools[] = EditContentImageAction::NAME;
        }

        return RichEditor::make($statePath)
            ->key("content-body-editor-{$locale}")
            ->label('Body')
            ->extraInputAttributes(['class' => 'laac-content-rich-editor-input'])
            ->tools($tools)
            ->fileAttachments($uploadsEnabled)
            ->fileAttachmentsDisk($mediaConfig->disk())
            ->fileAttachmentsDirectory($mediaConfig->directory())
            ->fileAttachmentsVisibility('public')
            ->fileAttachmentsAcceptedFileTypes($mediaConfig->acceptedMimeTypes())
            ->fileAttachmentsMaxSize($mediaConfig->maxFileSizeKilobytes())
            ->getFileAttachmentUrlUsing(
                fn (mixed $file): ?string => is_string($file) && $mediaConfig->managesPath($file)
                    ? Storage::disk($mediaConfig->disk())->url($file)
                    : null,
            )
            ->preventFileAttachmentPathTampering(
                $uploadsEnabled,
                fn (string $file): bool => $mediaConfig->managesPath($file)
                    && Storage::disk($mediaConfig->disk())->exists($file),
            )
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike', 'link'],
                ['h2', 'h3'],
                ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
                ['blockquote', 'code', 'codeBlock', 'bulletList', 'orderedList'],
                ['horizontalRule', ...$imageTools, 'undo', 'redo', EditHtmlSourceAction::NAME],
            ])
            ->columnSpanFull();
    }

    /** Expose the deterministic tool selection for form-level tests and future editor consumers. */
    public static function toolNames(bool $allowImageUploads): array
    {
        return $allowImageUploads
            ? [EditContentImageAction::NAME, EditHtmlSourceAction::NAME]
            : [EditHtmlSourceAction::NAME];
    }
}
