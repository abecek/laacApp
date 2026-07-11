<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketEmailDeliveryStatus;
use App\Domain\Support\SupportTicketPriority;
use App\Domain\Support\SupportTicketStatus;
use App\Filament\Resources\SupportTickets\Pages\EditSupportTicket;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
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
                TextEntry::make('messageTimeline')
                    ->label('Conversation')
                    ->state(fn (SupportTicket $record): string => self::messageTimelineHtml($record))
                    ->html()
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
            ]);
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

    private static function messageTimelineHtml(SupportTicket $record): string
    {
        if ($record->messages->isEmpty()) {
            return '<div class="text-sm text-stone-400">No messages yet.</div>';
        }

        return $record->messages
            ->map(static fn (SupportTicketMessage $message): string => self::messageHtml($message))
            ->implode('');
    }

    private static function messageHtml(SupportTicketMessage $message): string
    {
        $label = self::messageAuthorLabel($message);
        $createdAt = e($message->created_at?->format('Y-m-d H:i:s') ?? 'Unknown time');
        $body = nl2br(e($message->body));
        $authorToneClasses = self::messageToneClasses($message);
        $noteBadge = $message->is_internal_note
            ? self::messageBadgeHtml(
                'Internal note',
                'border-sky-700 bg-sky-950/60 text-sky-200',
            )
            : '';
        $emailBadge = self::messageEmailBadgeHtml($message);
        $attachmentHtml = $message->attachments->isEmpty()
            ? ''
            : '<div class="mt-4">'.$message->attachments
                ->map(
                    static fn (SupportTicketAttachment $attachment): string => self::attachmentPreviewHtml($attachment)
                )
                ->implode('').'</div>';

        return <<<HTML
<article class="mb-4 rounded-lg border p-4 {$authorToneClasses}">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-2 text-sm font-semibold text-stone-100">
            <span>{$label}</span>
            {$noteBadge}
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs text-stone-500">
            {$emailBadge}
            <span>{$createdAt}</span>
        </div>
    </div>
    <div class="mt-3 whitespace-pre-line text-sm leading-6 text-stone-300">{$body}</div>
    {$attachmentHtml}
</article>
HTML;
    }

    private static function messageToneClasses(SupportTicketMessage $message): string
    {
        if ($message->is_internal_note) {
            return 'border-sky-800 bg-sky-950/30';
        }

        return match ($message->getRawOriginal('author_type')) {
            SupportMessageAuthorType::AdminUser->value => 'border-amber-900/70 bg-amber-950/20',
            SupportMessageAuthorType::PublicUser->value,
            SupportMessageAuthorType::Guest->value => 'border-stone-700 bg-stone-900/60',
            default => 'border-stone-700 bg-stone-900/60',
        };
    }

    private static function messageAuthorLabel(SupportTicketMessage $message): string
    {
        return match ($message->getRawOriginal('author_type')) {
            SupportMessageAuthorType::AdminUser->value => e($message->authorAdminUser->nickname ?? 'Admin'),
            SupportMessageAuthorType::PublicUser->value => e($message->authorPublicUser->nickname ?? 'Public user'),
            SupportMessageAuthorType::Guest->value => 'Guest',
            SupportMessageAuthorType::System->value => 'System',
            default => 'Unknown',
        };
    }

    private static function messageEmailBadgeHtml(SupportTicketMessage $message): string
    {
        if (
            $message->is_internal_note ||
            $message->getRawOriginal('author_type') !== SupportMessageAuthorType::AdminUser->value
        ) {
            return '';
        }

        return match ($message->email_delivery_status) {
            SupportTicketEmailDeliveryStatus::Sent => self::messageBadgeHtml(
                'Email Sent',
                'border-emerald-700 bg-emerald-950/60 text-emerald-200',
            ),
            SupportTicketEmailDeliveryStatus::SendingFailed => self::messageBadgeHtml(
                'Email Sending Failed',
                'border-red-700 bg-red-950/60 text-red-200',
            ),
            SupportTicketEmailDeliveryStatus::EmailSkipped => self::messageBadgeHtml(
                'Email Skipped',
                'border-amber-700 bg-amber-950/60 text-amber-200',
            ),
            SupportTicketEmailDeliveryStatus::NotSent => self::messageBadgeHtml(
                'Email Not Sent',
                'border-stone-600 bg-stone-900 text-stone-300',
            ),
            default => '',
        };
    }

    private static function messageBadgeHtml(string $label, string $classes): string
    {
        return sprintf(
            '<span class="rounded border px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide %s">%s</span>',
            $classes,
            e($label),
        );
    }

    private static function attachmentPreviewHtml(SupportTicketAttachment $attachment): string
    {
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
