<?php

declare(strict_types=1);

namespace App\Filament\Resources\MediaAssets\Pages;

use App\Application\Content\MediaAssetEditor;
use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Models\AdminUser;
use App\Models\Content\MediaAsset;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditMediaAsset extends EditRecord
{
    protected static string $resource = MediaAssetResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser && $record instanceof MediaAsset, 403);

        return app(MediaAssetEditor::class)->update($actor, $record, $data);
    }
}
