<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentCategories\Pages;

use App\Application\Content\ContentCategoryEditor;
use App\Filament\Resources\ContentCategories\ContentCategoryResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateContentCategory extends CreateRecord
{
    protected static string $resource = ContentCategoryResource::class;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(ContentCategoryEditor::class)->save($actor, null, $data);
    }
}
