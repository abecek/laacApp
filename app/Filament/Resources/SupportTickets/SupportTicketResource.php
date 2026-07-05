<?php

declare(strict_types=1);

namespace App\Filament\Resources\SupportTickets;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicketAttachment;
use App\Filament\Resources\SupportTickets\Pages\EditSupportTicket;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\Support\SupportTicket;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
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
                Select::make('status')
                    ->options(self::statusOptions())
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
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
                    ->sortable(),
                TextColumn::make('publicUser.nickname')
                    ->label('Public User')
                    ->searchable(),
                TextColumn::make('contact_email')
                    ->label('Contact Email')
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(self::statusOptions()),
                SelectFilter::make('category')
                    ->options(self::categoryOptions()),
            ])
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
                    ->badge(),
                TextEntry::make('publicUser.nickname')
                    ->label('Public User')
                    ->placeholder('Guest'),
                TextEntry::make('contact_email')
                    ->label('Contact Email')
                    ->placeholder('None'),
                TextEntry::make('gamePosition')
                    ->label('Game Position')
                    ->state(fn (SupportTicket $record): string => self::gamePositionSummary($record)),
                TextEntry::make('firstMessage.body')
                    ->label('First Message')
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
            ->with(['publicUser', 'firstMessage.attachments', 'attachments']);
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            SupportTicketStatus::Open->value => 'Open',
            SupportTicketStatus::InReview->value => 'In review',
            SupportTicketStatus::Resolved->value => 'Resolved',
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

    public static function canUpdateStatus(): bool
    {
        return self::permissionChecker()->currentCan(AdminPermissionKey::SupportTicketsUpdate);
    }

    private static function permissionChecker(): AdminPermissionChecker
    {
        return app(AdminPermissionChecker::class);
    }

    private static function gamePositionSummary(SupportTicket $record): string
    {
        if ($record->game_position_x === null && $record->game_position_y === null && $record->game_position_z === null) {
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
        $previewUrl = route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]);
        $safeName = e($attachment->original_name);
        $safeMimeType = e($attachment->mime_type);
        $safeSize = number_format($attachment->size_bytes);

        return <<<HTML
<div class="mb-4 rounded-lg border border-stone-700 bg-stone-900/60 p-3">
    <a href="{$previewUrl}" target="_blank" rel="noopener noreferrer">
        <img src="{$previewUrl}" alt="{$safeName}" class="max-h-56 rounded border border-stone-700 bg-stone-950" loading="lazy">
    </a>
    <div class="mt-3 text-sm text-stone-200">
        <div class="font-medium">{$safeName}</div>
        <div class="text-xs text-stone-400">{$safeMimeType} • {$safeSize} bytes</div>
        <div class="mt-2">
            <a href="{$previewUrl}" target="_blank" rel="noopener noreferrer" class="text-amber-300 underline hover:text-amber-200">
                Open preview
            </a>
        </div>
    </div>
</div>
HTML;
    }
}
