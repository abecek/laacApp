<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor\Actions;

use App\Application\Content\ContentMediaConfiguration;
use App\Filament\Forms\Components\RichEditor\RichEditorResolver;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.CyclomaticComplexity")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class EditContentImageAction
{
    public const string NAME = 'editContentImage';

    public static function tool(string $locale, string $statePath): RichEditorTool
    {
        return RichEditorTool::make(self::NAME)
            ->label('Insert or edit image')
            ->icon(Heroicon::Photo)
            ->activeKey('image')
            ->jsHandler(
                '$wire.mountAction('.Js::from(self::NAME)->toHtml().', {'
                .' editorSelection, alt: $getEditor()?.getAttributes(\'image\')?.alt ?? null,'
                .' id: $getEditor()?.getAttributes(\'image\')?.id ?? null,'
                .' src: $getEditor()?.getAttributes(\'image\')?.src ?? null,'
                .' locale: '.Js::from($locale)->toHtml().','
                .' statePath: '.Js::from($statePath)->toHtml()
                .' })',
            );
    }

    public static function make(): Action
    {
        $mediaConfig = app(ContentMediaConfiguration::class);

        return Action::make(self::NAME)
            ->label('Insert or edit image')
            ->modalHeading(fn (array $arguments): string => filled($arguments['src'] ?? null)
                ? 'Edit image'
                : 'Insert image')
            ->modalDescription(
                'Upload a JPEG, PNG, or WebP image. The alternative text describes the image to screen readers '
                .'and is required for accessible public content.',
            )
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel(fn (array $arguments): string => filled($arguments['src'] ?? null)
                ? 'Apply image changes'
                : 'Insert image')
            ->fillForm(fn (array $arguments): array => [
                'alt' => is_string($arguments['alt'] ?? null) ? $arguments['alt'] : null,
            ])
            ->schema(fn (array $arguments): array => [
                FileUpload::make('file')
                    ->label('Image file')
                    ->acceptedFileTypes($mediaConfig->acceptedMimeTypes())
                    ->maxSize($mediaConfig->maxFileSizeKilobytes())
                    ->storeFiles(false)
                    ->required(blank($arguments['src'] ?? null))
                    ->helperText(sprintf(
                        'Allowed: JPEG, PNG, WebP. Maximum size: %s MB.',
                        rtrim(rtrim(number_format($mediaConfig->maxFileSizeKilobytes() / 1_024, 1), '0'), '.'),
                    )),
                TextInput::make('alt')
                    ->label('Alternative text')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $arguments, array $data, HasSchemas $livewire): void {
                $editor = app(RichEditorResolver::class)->resolve($livewire, $arguments);
                $file = $data['file'] ?? null;

                if ($file instanceof TemporaryUploadedFile) {
                    $id = (string) Str::orderedUuid();
                    data_set($livewire, "componentFileAttachments.{$editor->getStatePath()}.{$id}", $file);
                    $src = $editor->getUploadedFileAttachmentTemporaryUrl($file);
                }

                $alt = is_string($data['alt'] ?? null) ? trim($data['alt']) : null;

                if (filled($arguments['src'] ?? null)) {
                    $selection = is_array($arguments['editorSelection'] ?? null)
                        ? $arguments['editorSelection']
                        : [];

                    if (($selection['type'] ?? null) !== 'node') {
                        $selection['type'] = 'node';
                        $selection['anchor'] = max(0, ((int) ($selection['anchor'] ?? 1)) - 1);
                        unset($selection['head']);
                    }

                    $editor->runCommands([
                        EditorCommand::make('updateAttributes', arguments: [
                            'image',
                            [
                                'alt' => $alt,
                                'id' => $id ?? ($arguments['id'] ?? null),
                                'src' => $src ?? $arguments['src'],
                            ],
                        ]),
                    ], editorSelection: $selection);

                    return;
                }

                if (blank($id ?? null) || blank($src ?? null)) {
                    return;
                }

                $editor->runCommands([
                    EditorCommand::make('insertContent', arguments: [[
                        'type' => 'image',
                        'attrs' => [
                            'alt' => $alt,
                            'id' => $id,
                            'src' => $src,
                        ],
                    ]]),
                ], editorSelection: is_array($arguments['editorSelection'] ?? null)
                    ? $arguments['editorSelection']
                    : null);
            });
    }
}
