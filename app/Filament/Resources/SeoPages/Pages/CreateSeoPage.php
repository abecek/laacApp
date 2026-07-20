<?php

declare(strict_types=1);

namespace App\Filament\Resources\SeoPages\Pages;

use App\Application\Content\ManualSeoPageEditor;
use App\Filament\Resources\SeoPages\SeoPageResource;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateSeoPage extends CreateRecord
{
    protected static string $resource = SeoPageResource::class;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof AdminUser, 403);

        return app(ManualSeoPageEditor::class)->create($actor, $data);
    }
}
