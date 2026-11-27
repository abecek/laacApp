<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAlbums;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Content\GalleryPublication;
use App\Application\Localization\PublicLocaleRegistry;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\AdminUser;
use App\Models\Content\GalleryPhoto;
use App\Models\Content\MediaAlbum;
use App\Models\Content\MediaAsset;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class GalleryAlbumActions
{
    public static function publication(MediaAlbum $album): Action
    {
        return Action::make('galleryPublication')->label('Gallery publication')->visible(self::canPublish(...))
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel('Save gallery settings')
            ->fillForm(fn (): array => self::data($album))->schema(fn (): array => self::fields($album))
            ->action(function (array $data, Action $action): void {
                $actor = app(AdminPermissionChecker::class)->currentAdminUser();
                abort_unless($actor instanceof AdminUser, 403);
                // The action receives its record from the album edit page.
                $record = $action->getRecord();
                abort_unless($record instanceof MediaAlbum, 404);
                try {
                    app(GalleryPublication::class)->save($actor, $record, $data);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Could not save gallery settings')
                        ->body($exception->validator->errors()->first())->send();
                    throw new Halt;
                } catch (QueryException $exception) {
                    report($exception);
                    Notification::make()->danger()->title('Could not save gallery settings')->send();
                    throw new Halt;
                }
                Notification::make()->success()->title('Gallery settings saved')->send();
            })->record($album);
    }

    public static function preview(MediaAlbum $album): Action
    {
        return Action::make('galleryPreview')->label('Preview gallery album')->visible(self::canPublish(...))
            ->color('gray')->url(route('admin.gallery.album', ['album' => $album->id]))->openUrlInNewTab();
    }

    private static function canPublish(): bool
    {
        $permissions = app(AdminPermissionChecker::class);

        return $permissions->currentCan(AdminPermissionKey::ContentMediaView)
            && $permissions->currentCan(AdminPermissionKey::GalleryPublish);
    }

    private static function data(MediaAlbum $album): array
    {
        $album->refresh();
        $locale = app(PublicLocaleRegistry::class)->default();

        return [
            ...$album->only(['gallery_published', 'gallery_slug', 'gallery_order', 'gallery_cover_asset_id']),
            'show_in_sidebar' => $album->gallery_in_sidebar,
            'gallery_translations' => $album->gallery_translations ?? [],
            'photos' => $album->galleryPhotos()->with('asset')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (GalleryPhoto $photo): array => [
                    ...$photo->only(['media_asset_id', 'is_published']),
                    'alt' => ['default' => $photo->getAltText($locale)],
                ])->all(),
        ];
    }

    private static function fields(MediaAlbum $album): array
    {
        $registry = app(PublicLocaleRegistry::class);
        $locales = $registry->all();
        $defaultLanguage = $locales[$registry->default()]['name'];
        $assets = $album->assets()
            ->whereNull('purged_at')
            ->whereHas('variants', fn ($query) => $query->where('key', 'thumbnail'))->orderBy('display_name')->get()->mapWithKeys(
                fn (MediaAsset $asset): array => [$asset->id => $asset->getDisplayLabel()],
            )->all();

        return [
            Toggle::make('gallery_published')->label('Publish album')->default(false),
            Toggle::make('show_in_sidebar')->label('Use this album in the Gallery sidebar')->default(false)
                ->helperText('You can select several albums. Each page load shows one of the selected published albums at random.'),
            TextInput::make('gallery_slug')->label('Public slug')->maxLength(120)
                ->helperText('For example, server-screenshots.'),
            TextInput::make('gallery_order')->label('Display order')->numeric()->minValue(0)->default(0)->required(),
            Tabs::make('Album translations')->tabs(collect($locales)->map(fn (array $locale, string $code): Tab => Tab::make($locale['name'])->schema([
                TextInput::make("gallery_translations.$code.title")->label('Public title')->maxLength(255),
                Textarea::make("gallery_translations.$code.description")->label('Description')->maxLength(2000),
            ]))->values()->all()),
            Select::make('gallery_cover_asset_id')->label('Cover photo')->options($assets)->searchable()
                ->placeholder('First published photo'),
            Repeater::make('photos')->label('Gallery photos')->addActionLabel('Add photo to gallery')
                ->schema([
                    Select::make('media_asset_id')->label('Album image')->options($assets)->searchable()->required()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems()->live()
                        ->afterStateUpdated(function (Get $get, Set $set, mixed $state, mixed $old) use ($assets): void {
                            $name = is_numeric($state) ? ($assets[(int) $state] ?? null) : null;
                            $previous = is_numeric($old) ? ($assets[(int) $old] ?? null) : null;
                            $alt = $get('alt.default');
                            if ($name !== null && (blank($alt) || $alt === $previous)) {
                                $set('alt.default', $name);
                            }
                        }),
                    Toggle::make('is_published')->label('Publish photo')->default(false),
                    TextInput::make('alt.default')->label('Alt text · '.$defaultLanguage)->maxLength(255)
                        ->helperText('Uses the image name when left empty. Shared across gallery languages.'),
                ])->columns(2)->reorderable()->collapsible()->defaultItems(0),
        ];
    }
}
