<?php

declare(strict_types=1);

namespace App\Filament\Resources\Announcements\Pages;

use App\Application\Content\AnnouncementEditor;
use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Models\AdminUser;
use App\Models\Content\Announcement;
use App\Models\Content\AnnouncementTranslation;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAnnouncement extends EditRecord
{
    protected static string $resource = AnnouncementResource::class;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $announcement = $this->getRecord();
        assert($announcement instanceof Announcement);
        $announcement->loadMissing('translations');
        $data['translations'] = $announcement->translations->mapWithKeys(
            fn (AnnouncementTranslation $translation): array => [
                $translation->locale => [
                    'title' => $translation->title,
                    'message' => $translation->message,
                    'link_label' => $translation->link_label,
                ],
            ],
        )->all();

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Announcement);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(AnnouncementEditor::class)->save($actor, $record, $data);
    }
}
