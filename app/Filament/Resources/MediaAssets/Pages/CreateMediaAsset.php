<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAssets\Pages;

use App\Application\Content\StoreMediaAsset;
use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

class CreateMediaAsset extends CreateRecord
{
    protected static string $resource = MediaAssetResource::class;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        $upload = $data['upload'] ?? null;
        abort_unless($actor instanceof AdminUser && $upload instanceof UploadedFile, 403);

        return app(StoreMediaAsset::class)->store(
            $actor,
            $upload,
            is_string($data['display_name'] ?? null) ? $data['display_name'] : null,
            is_array($data['album_ids'] ?? null) ? $data['album_ids'] : [],
            (bool) ($data['gallery_only'] ?? false),
        );
    }
}
