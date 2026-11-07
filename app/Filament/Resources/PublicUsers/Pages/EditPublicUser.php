<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicUsers\Pages;

use App\Application\Admin\ModeratePublicUserStatus;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Support\GameBanActions;
use App\Models\AdminUser;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPublicUser extends EditRecord
{
    protected static string $resource = PublicUserResource::class;

    /**
     * Record explicit edit-form views without logging public user list browsing.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->recordEditViewed();
    }

    /**
     * Use the same ban actions as the detail page; the status form cannot bypass them.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function getHeaderActions(): array
    {
        $user = $this->getRecord();
        assert($user instanceof User);

        return GameBanActions::forUser($user);
    }

    /**
     * Keep only moderation-safe fields in the edit form.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            'status' => $data['status'],
            'moderation_reason' => null,
        ];
    }

    /**
     * Moderate public user status without exposing public identity fields for editing.
     *
     * @param  array<string, mixed>  $data
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();

        assert($actor instanceof AdminUser);
        assert($record instanceof User);

        return app(ModeratePublicUserStatus::class)->changeStatus(
            $actor,
            $record,
            isset($data['status']) ? (string) $data['status'] : $record->status->value,
            isset($data['moderation_reason']) ? (string) $data['moderation_reason'] : null,
        );
    }

    /**
     * Store a minimal actor/target audit row for opening the public user moderation form.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function recordEditViewed(): void
    {
        $actor = Filament::auth()->user();
        $record = $this->getRecord();

        if (! $actor instanceof AdminUser || ! $record instanceof User) {
            return;
        }

        app(RecordAdminUserActivity::class)->recordForPublicUser(
            $actor,
            AdminUserActivityType::PublicUserEditViewed,
            $record,
            ['target_public_user_id' => $record->getKey()],
        );
    }
}
