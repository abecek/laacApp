<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentEntries\Pages;

use App\Application\Content\ContentEntryEditor;
use App\Filament\Resources\ContentEntries\ContentEntryResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateContentEntry extends CreateRecord
{
    protected static string $resource = ContentEntryResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(ContentEntryEditor::class)->save($actor, null, $data);
    }
}
