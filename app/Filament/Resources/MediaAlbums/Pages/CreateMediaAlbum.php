<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAlbums\Pages;

use App\Application\Content\MediaAlbumEditor;
use App\Filament\Resources\MediaAlbums\MediaAlbumResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateMediaAlbum extends CreateRecord
{
    protected static string $resource = MediaAlbumResource::class;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(MediaAlbumEditor::class)->save($actor, null, $data);
    }
}
