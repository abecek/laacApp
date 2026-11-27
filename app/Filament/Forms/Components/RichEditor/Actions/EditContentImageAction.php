<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components\RichEditor\Actions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\ContentMediaConfiguration;
use App\Application\Content\MediaAssetUrlGenerator;
use App\Application\Content\StoreMediaAsset;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Forms\Components\MediaAssetPicker;
use App\Filament\Forms\Components\RichEditor\RichEditorResolver;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor as FilamentRichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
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
                'Choose a reusable Media Library image or upload a new one. Alternative text is stored with this '
                .'content image and remains independent from the library name.',
            )
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel(fn (array $arguments): string => filled($arguments['src'] ?? null)
                ? 'Apply image changes'
                : 'Insert image')
            ->fillForm(function (array $arguments) use ($canBrowse): array {
                $uuid = MediaAsset::query()
                    ->where('gallery_only', false)
                    ->where('uuid', $arguments['id'] ?? null)
                    ->value('uuid');

                return [
                    'alt' => is_string($arguments['alt'] ?? null) ? $arguments['alt'] : null,
                    'media_asset_uuid' => $uuid,
                    'selection_mode' => $canBrowse ? 'library' : 'upload',
                    'album_ids' => [],
                ];
            })
            ->schema(fn (array $arguments): array => self::schema(
                $arguments,
                $mediaConfig,
                $canBrowse,
                $canUpload,
            ))
            ->action(self::applyImage(...));
    }

    /** @return array<int, Tabs|Hidden|TextInput> */
    private static function schema(
        array $arguments,
        ContentMediaConfiguration $mediaConfig,
        bool $canBrowse,
        bool $canUpload,
    ): array {
        $tabs = [];

        if ($canBrowse) {
            $tabs[] = Tab::make('Media Library')->schema([
                MediaAssetPicker::make('media_asset_uuid')
                    ->label('Media Library image')
                    ->helperText('Only thumbnail variants are loaded. The original is used when the content is rendered.'),
            ]);
        }

        if ($canUpload) {
            $tabs[] = Tab::make('Upload new')->schema([
                FileUpload::make('file')
                    ->label('Image file')
                    ->acceptedFileTypes($mediaConfig->acceptedMimeTypes())
                    ->maxSize($mediaConfig->maxFileSizeKilobytes())
                    ->storeFiles(false)
                    ->required(! $canBrowse && blank($arguments['src'] ?? null))
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        if (! $state instanceof TemporaryUploadedFile) {
                            return;
                        }

                        $set('selection_mode', 'upload');
                        $set('media_asset_uuid', null);
                    })
                    ->helperText(sprintf(
                        'The upload becomes a reusable Media Library asset when you insert the image. '
                        .'Allowed: JPEG, PNG, WebP. Maximum size: %s MB.',
                        rtrim(rtrim(number_format($mediaConfig->maxFileSizeKilobytes() / 1_024, 1), '0'), '.'),
                    )),
                TextInput::make('display_name')
                    ->label('Library display name')
                    ->maxLength(255),
                Select::make('album_ids')
                    ->label('Albums')
                    ->options(fn (): array => MediaAlbum::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->helperText('Optional organization inside the Media Library.'),
            ]);
        }

        return [
            Hidden::make('selection_mode'),
            Tabs::make('Image source')->tabs($tabs)->contained(false),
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
        $mode = is_string($data['selection_mode'] ?? null)
            ? $data['selection_mode']
            : ($file instanceof TemporaryUploadedFile ? 'upload' : 'library');

        if ($mode === 'upload' && $file instanceof TemporaryUploadedFile) {
            return app(StoreMediaAsset::class)->store(
                $actor,
                $file,
                is_string($data['display_name'] ?? null) ? $data['display_name'] : null,
                is_array($data['album_ids'] ?? null) ? $data['album_ids'] : [],
            );
        }

        if ($mode === 'upload') {
            throw ValidationException::withMessages([
                'file' => 'Choose an image file to upload.',
            ]);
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
            ->where('gallery_only', false)
            ->where('uuid', $data['media_asset_uuid'])
            ->whereNull('purged_at')
            ->first();
    }
}
