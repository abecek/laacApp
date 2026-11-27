<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAlbums\Pages;

use App\Application\Content\MediaAlbumEditor;
use App\Filament\Resources\MediaAlbums\GalleryAlbumActions;
use App\Filament\Resources\MediaAlbums\MediaAlbumResource;
use App\Models\AdminUser;
use App\Models\Content\MediaAlbum;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class EditMediaAlbum extends EditRecord
{
    protected static string $resource = MediaAlbumResource::class;

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    protected function getHeaderActions(): array
    {
        $album = $this->getRecord();
        assert($album instanceof MediaAlbum);

        return [GalleryAlbumActions::preview($album), GalleryAlbumActions::publication($album)];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser && $record instanceof MediaAlbum, 403);

        return app(MediaAlbumEditor::class)->save($actor, $record, $data);
    }
}
