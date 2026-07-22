<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor\Actions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ContentMediaConfiguration;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Content\StoreMediaAsset;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Forms\Components\RichEditor\RichEditorResolver;
use App\Models\AdminUser;
use App\Models\Content\MediaAsset;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor as FilamentRichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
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
        $permissions = app(AdminPermissionChecker::class);
        $canBrowse = $permissions->currentCan(AdminPermissionKey::ContentMediaView);
        $canUpload = $permissions->currentCan(AdminPermissionKey::ContentMediaUpload);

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
                'media_asset_uuid' => MediaAsset::query()
                    ->where('uuid', $arguments['id'] ?? null)
                    ->value('uuid'),
            ])
            ->schema(fn (array $arguments): array => self::schema(
                $arguments,
                $mediaConfig,
                $canBrowse,
                $canUpload,
            ))
            ->action(self::applyImage(...));
    }

    /** @return array<int, Select|FileUpload|TextInput> */
    private static function schema(
        array $arguments,
        ContentMediaConfiguration $mediaConfig,
        bool $canBrowse,
        bool $canUpload,
    ): array {
        return [
            Select::make('media_asset_uuid')
                ->label('Media Library image')
                ->options(fn (): array => MediaAsset::query()
                    ->whereNull('purged_at')
                    ->latest('id')
                    ->limit(500)
                    ->get()
                    ->mapWithKeys(fn (MediaAsset $asset): array => [
                        $asset->uuid => $asset->display_name
                            ?: "Image #{$asset->getKey()} ({$asset->width}×{$asset->height})",
                    ])
                    ->all())
                ->searchable()
                ->visible($canBrowse)
                ->helperText('Select a reusable image already stored in the Media Library.'),
            FileUpload::make('file')
                ->label('Image file')
                ->acceptedFileTypes($mediaConfig->acceptedMimeTypes())
                ->maxSize($mediaConfig->maxFileSizeKilobytes())
                ->storeFiles(false)
                ->required(! $canBrowse && blank($arguments['src'] ?? null))
                ->visible($canUpload)
                ->helperText(sprintf(
                    'A new upload is added to the Media Library. Allowed: JPEG, PNG, WebP. Maximum size: %s MB.',
                    rtrim(rtrim(number_format($mediaConfig->maxFileSizeKilobytes() / 1_024, 1), '0'), '.'),
                )),
            TextInput::make('display_name')
                ->label('Library display name')
                ->maxLength(255)
                ->visible($canUpload),
            TextInput::make('alt')->label('Alternative text')->required()->maxLength(255),
        ];
    }

    private static function applyImage(array $arguments, array $data, HasSchemas $livewire): void
    {
        $editor = app(RichEditorResolver::class)->resolve($livewire, $arguments);
        $asset = self::selectedAsset($data);
        $attributes = self::imageAttributes($asset, $arguments, $data);

        if (filled($arguments['src'] ?? null)) {
            self::updateImage($editor, $arguments, $attributes);

            return;
        }

        if (blank($attributes['id']) || blank($attributes['src'])) {
            throw ValidationException::withMessages([
                'media_asset_uuid' => 'Select a Media Library image or upload a new one.',
            ]);
        }

        $editor->runCommands([
            EditorCommand::make('insertContent', arguments: [[
                'type' => 'image',
                'attrs' => $attributes,
            ]]),
        ], editorSelection: is_array($arguments['editorSelection'] ?? null)
            ? $arguments['editorSelection']
            : null);
    }

    /** @return array{alt:?string,id:?string,src:?string} */
    private static function imageAttributes(?MediaAsset $asset, array $arguments, array $data): array
    {
        return [
            'alt' => is_string($data['alt'] ?? null) ? trim($data['alt']) : null,
            'id' => $asset instanceof MediaAsset
                ? $asset->uuid
                : (is_string($arguments['id'] ?? null) ? $arguments['id'] : null),
            'src' => $asset instanceof MediaAsset
                ? app(MediaAssetUrlGenerator::class)->forAsset($asset)
                : (is_string($arguments['src'] ?? null) ? $arguments['src'] : null),
        ];
    }

    /** @param array{alt:?string,id:?string,src:?string} $attributes */
    private static function updateImage(
        FilamentRichEditor $editor,
        array $arguments,
        array $attributes,
    ): void {
        $selection = is_array($arguments['editorSelection'] ?? null)
            ? $arguments['editorSelection']
            : [];

        if (($selection['type'] ?? null) !== 'node') {
            $selection['type'] = 'node';
            $selection['anchor'] = max(0, ((int) ($selection['anchor'] ?? 1)) - 1);
            unset($selection['head']);
        }

        $editor->runCommands([
            EditorCommand::make('updateAttributes', arguments: ['image', $attributes]),
        ], editorSelection: $selection);
    }

    private static function selectedAsset(array $data): ?MediaAsset
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);
        $file = $data['file'] ?? null;

        if ($file instanceof TemporaryUploadedFile) {
            return app(StoreMediaAsset::class)->store(
                $actor,
                $file,
                is_string($data['display_name'] ?? null) ? $data['display_name'] : null,
            );
        }

        if (! is_string($data['media_asset_uuid'] ?? null) || $data['media_asset_uuid'] === '') {
            return null;
        }

        abort_unless(
            app(AdminPermissionChecker::class)->can($actor, AdminPermissionKey::ContentMediaView),
            403,
        );

        return MediaAsset::query()
            ->with('variants')
            ->where('uuid', $data['media_asset_uuid'])
            ->whereNull('purged_at')
            ->first();
    }
}
