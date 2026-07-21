<?php

declare(strict_types=1);

namespace App\Filament\Resources\Announcements\Pages;

use App\Application\Content\AnnouncementEditor;
use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAnnouncement extends CreateRecord
{
    protected static string $resource = AnnouncementResource::class;

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(AnnouncementEditor::class)->save($actor, null, $data);
    }
}
