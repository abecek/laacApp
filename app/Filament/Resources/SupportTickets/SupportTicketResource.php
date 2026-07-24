<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Support\SupportTicketPriority;
use App\Domain\Support\SupportTicketStatus;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\SupportTickets\Pages\EditSupportTicket;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.TooManyMethods")
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
class SupportTicketResource extends Resource
{
    protected static ?string $model = SupportTicket::class;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?string $navigationLabel = 'Support Tickets';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category')
                    ->options(self::categoryOptions())
                    ->required(),
                Select::make('status')
                    ->options(self::statusOptions())
                    ->required(),
                Select::make('priority')
                    ->options(self::priorityOptions())
                    ->placeholder('No priority'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(self::tableColumns())
            ->filters(self::tableFilters())
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (): bool => self::canUpdateStatus()),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('id')
                    ->label('Ticket'),
                TextEntry::make('subject'),
                TextEntry::make('category')
                    ->badge(),
                TextEntry::make('status')
                    ->badge(),
                TextEntry::make('priority')
                    ->badge()
                    ->placeholder('None'),
                TextEntry::make('publicUser.nickname')
                    ->label('Public User')
                    ->extraEntryWrapperAttributes(
                        fn (SupportTicket $record): array => self::publicUserUrl($record) === null
                            ? []
                            : ['class' => 'laac-admin-resource-link'],
                    )
                    ->url(fn (SupportTicket $record): ?string => self::publicUserUrl($record))
                    ->placeholder('Guest'),
                TextEntry::make('assignedAdminUser.nickname')
                    ->label('Assigned Admin')
                    ->placeholder('Unassigned'),
                TextEntry::make('contact_email')
                    ->label('Contact Email')
                    ->placeholder('None'),
                TextEntry::make('gamePosition')
                    ->label('Game Position')
                    ->state(fn (SupportTicket $record): string => self::gamePositionSummary($record)),
                ViewEntry::make('conversation')
                    ->label('Conversation')
                    ->view('filament.support-tickets.conversation')
                    ->viewData(fn ($livewire): array => ['livewire' => $livewire])
                    ->columnSpanFull(),
                ViewEntry::make('linkedDuplicates')
                    ->label('Linked Duplicates')
                    ->view('filament.support-tickets.linked-duplicates')
                    ->viewData(fn ($livewire): array => ['livewire' => $livewire])
                    ->columnSpanFull(),
                TextEntry::make('attachmentsSummary')
                    ->label('Attachments')
                    ->state(fn (SupportTicket $record): string => self::attachmentsSummary($record))
                    ->html()
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
                TextEntry::make('closed_at')
                    ->dateTime()
                    ->placeholder('Open'),
            ]);
    }

    public static function canAccess(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsView);
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return self::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return self::canUpdateStatus();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListSupportTickets::route('/'),
            'view' => ViewSupportTicket::route('/{record}'),
            'edit' => EditSupportTicket::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'publicUser',
                'assignedAdminUser',
                'messages.authorPublicUser',
                'messages.authorAdminUser',
                'messages.attachments',
                'attachments',
                'duplicateLinksAsSource.duplicateTicket',
                'duplicateLinksAsDuplicate.ticket',
            ]);
    }

    private static function publicUserUrl(SupportTicket $record): ?string
    {
        if ($record->public_user_id === null || ! PublicUserResource::canAccess()) {
            return null;
        }

        return PublicUserResource::getUrl('view', ['record' => $record->public_user_id]);
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            SupportTicketStatus::Open->value => 'Open',
            SupportTicketStatus::WaitingAdmin->value => 'Waiting admin',
            SupportTicketStatus::WaitingUser->value => 'Waiting user',
            SupportTicketStatus::Resolved->value => 'Resolved',
            SupportTicketStatus::Rejected->value => 'Rejected',
            SupportTicketStatus::Duplicated->value => 'Duplicated',
            SupportTicketStatus::Closed->value => 'Closed',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return [
            'general' => 'General',
            'account_access' => 'Account access',
            'email_verification' => 'Email verification',
            'password_security' => 'Password security',
            'recovery_key_change_security' => 'Recovery key change security',
            'recovery_key_email_change_security' => 'Recovery key email change security',
            'email_change_security' => 'Email change security',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function priorityOptions(): array
    {
        return [
            SupportTicketPriority::Low->value => 'Low',
            SupportTicketPriority::Normal->value => 'Normal',
            SupportTicketPriority::High->value => 'High',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function priorityFilterOptions(): array
    {
        return ['__none' => 'No priority'] + self::priorityOptions();
    }

    public static function canUpdateStatus(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsStatusUpdate)
            || self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsUpdate);
    }

    public static function canReply(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsReply);
    }

    public static function canAssign(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsAssign);
    }

    public static function canCreateNotes(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsNotesCreate);
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    /**
     * @return array<int, TextColumn>
     */
    private static function tableColumns(): array
    {
        return [
            TextColumn::make('id')
                ->label('Ticket')
                ->sortable(),
            TextColumn::make('subject')
                ->searchable()
                ->sortable()
                ->limit(60),
            TextColumn::make('category')
                ->badge()
                ->sortable(),
            TextColumn::make('status')
                ->badge()
                ->sortable(),
            TextColumn::make('priority')
                ->badge()
                ->placeholder('None')
                ->sortable(),
            TextColumn::make('publicUser.nickname')
                ->label('Public User')
                ->searchable(),
            TextColumn::make('assignedAdminUser.nickname')
                ->label('Assigned Admin')
                ->placeholder('Unassigned')
                ->searchable(),
            TextColumn::make('contact_email')
                ->label('Contact Email')
                ->searchable(),
            TextColumn::make('last_activity_at')
                ->label('Last Activity')
                ->since()
                ->sortable(),
            TextColumn::make('created_at')
                ->dateTime()
                ->sortable(),
        ];
    }

    /**
     * @return array<int, Filter|SelectFilter>
     */
    private static function tableFilters(): array
    {
        return [
            SelectFilter::make('status')
                ->options(self::statusOptions())
                ->multiple(),
            SelectFilter::make('category')
                ->options(self::categoryOptions()),
            SelectFilter::make('priority')
                ->options(self::priorityFilterOptions())
                ->query(fn (Builder $query, array $data): Builder => self::applyPriorityFilter($query, $data)),
            SelectFilter::make('assigned_admin_user_id')
                ->label('Assigned Admin')
                ->options(self::assignedAdminFilterOptions())
                ->searchable()
                ->query(fn (Builder $query, array $data): Builder => self::applyAssignedAdminFilter($query, $data)),
            Filter::make('public_user')
                ->label('Public User')
                ->form([
                    TextInput::make('value')
                        ->label('Public User')
                        ->placeholder('Type at least 3 characters'),
                ])
                ->query(fn (Builder $query, array $data): Builder => self::applyPublicUserFilter($query, $data)),
            Filter::make('contact_email')
                ->label('Contact Email')
                ->form([
                    TextInput::make('value')
                        ->label('Contact Email')
                        ->placeholder('Type at least 3 characters'),
                ])
                ->query(fn (Builder $query, array $data): Builder => self::applyContactEmailFilter($query, $data)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function assignedAdminFilterOptions(): array
    {
        return ['__none' => 'Unassigned'] + AdminUser::query()
            ->orderBy('nickname')
            ->pluck('nickname', 'id')
            ->all();
    }

    private static function normalizedFilterSearchValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalizedValue = trim($value);

        return mb_strlen($normalizedValue) >= 3 ? $normalizedValue : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function applyPriorityFilter(Builder $query, array $data): Builder
    {
        $value = $data['value'] ?? null;

        return match ($value) {
            '__none' => $query->whereNull('priority'),
            null, '' => $query,
            default => $query->where('priority', $value),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function applyAssignedAdminFilter(Builder $query, array $data): Builder
    {
        $value = $data['value'] ?? null;

        return match ($value) {
            '__none' => $query->whereNull('assigned_admin_user_id'),
            null, '' => $query,
            default => $query->where('assigned_admin_user_id', $value),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function applyPublicUserFilter(Builder $query, array $data): Builder
    {
        $value = self::normalizedFilterSearchValue($data['value'] ?? null);

        if ($value === null) {
            return $query;
        }

        return $query->whereHas('publicUser', function (Builder $publicUserQuery) use ($value): void {
            $publicUserQuery->where('nickname', 'like', '%'.$value.'%');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function applyContactEmailFilter(Builder $query, array $data): Builder
    {
        $value = self::normalizedFilterSearchValue($data['value'] ?? null);

        if ($value === null) {
            return $query;
        }

        return $query->where('contact_email', 'like', '%'.$value.'%');
    }

    private static function gamePositionSummary(SupportTicket $record): string
    {
        if (
            $record->game_position_x === null &&
            $record->game_position_y === null &&
            $record->game_position_z === null
        ) {
            return 'Not provided';
        }

        return sprintf(
            'X: %s, Y: %s, Z: %s',
            $record->game_position_x ?? '-',
            $record->game_position_y ?? '-',
            $record->game_position_z ?? '-',
        );
    }

    private static function attachmentsSummary(SupportTicket $record): string
    {
        $attachments = $record->attachments;

        if ($attachments->isEmpty()) {
            return 'No attachments';
        }

        return $attachments
            ->map(static fn (SupportTicketAttachment $attachment): string => self::attachmentPreviewHtml($attachment))
            ->implode('');
    }

    private static function attachmentPreviewHtml(SupportTicketAttachment $attachment): string
    {
        if ($attachment->wasRemovedByRetention()) {
            $safeName = e($attachment->original_name);
            $safeMode = e($attachment->retention_mode ?? 'retention');

            return <<<HTML
<div class="mb-4 rounded-lg border border-stone-700 bg-stone-900/60 p-3">
    <div class="text-sm text-stone-200">
        <div class="font-medium">{$safeName}</div>
        <div class="mt-1 text-xs text-stone-400">
            Attachment existed, but was removed from hot storage by {$safeMode} retention.
        </div>
    </div>
</div>
HTML;
        }

        $previewUrl = route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]);
        $safeName = e($attachment->original_name);
        $safeMimeType = e($attachment->mime_type ?: 'unknown');
        $safeSize = number_format($attachment->size_bytes);

        return <<<HTML
<div class="mb-4 rounded-lg border border-stone-700 bg-stone-900/60 p-3">
    <a href="{$previewUrl}" target="_blank" rel="noopener noreferrer">
        <img
            src="{$previewUrl}"
            alt="{$safeName}"
            class="max-h-56 rounded border border-stone-700 bg-stone-950"
            loading="lazy"
        >
    </a>
    <div class="mt-3 text-sm text-stone-200">
        <div class="font-medium">{$safeName}</div>
        <div class="text-xs text-stone-400">{$safeMimeType} • {$safeSize} bytes</div>
        <div class="mt-2">
            <a
                href="{$previewUrl}"
                target="_blank"
                rel="noopener noreferrer"
                class="text-amber-300 underline hover:text-amber-200"
            >
                Open preview
            </a>
        </div>
    </div>
</div>
HTML;
    }
}
