<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPayments;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\ViewModels\PointPaymentPresentation;
use App\Application\ItemShop\ViewModels\PointPaymentPrice;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\ItemShop\PointPaymentState;
use App\Filament\Resources\PointPayments\Pages\ListPointPayments;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Support\ShopNavigation;
use App\Filament\Support\ShopTableFilters;
use App\Models\ItemShop\ShopPointPayment;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class PointPaymentResource extends Resource
{
    use ShopNavigation;

    protected static ?string $model = ShopPointPayment::class;

    protected static ?string $navigationLabel = 'Point Payments';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'id';

    public static function canViewAny(): bool
    {
        return app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopPointPaymentsView);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function table(Table $table): Table
    {
        $presentation = app(PointPaymentPresentation::class);
        $states = [];
        foreach (PointPaymentState::cases() as $state) {
            $states[$state->value] = $presentation->getStateLabel($state);
        }

        return $table->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->label('Payment ID')->searchable()->copyable(),
                TextColumn::make('buyer_id')->label('LAAC account ID')->sortable()
                    ->url(self::getBuyerUrl(...)),
                TextColumn::make('pack_name')->label('Pack')->searchable(),
                TextColumn::make('gateway')->label(__('Payment gateway'))->sortable()
                    ->formatStateUsing(fn (string $state): string => $presentation->getGatewayLabel($state)),
                TextColumn::make('mode')->label(__('Payment mode'))->badge()
                    ->formatStateUsing(fn (string $state): string => $presentation->getModeLabel($state)),
                TextColumn::make('amount')->label('Amount')->sortable()
                    ->formatStateUsing(fn (int $state, ShopPointPayment $record): string => PointPaymentPrice::format($state, $record->currency)),
                TextColumn::make('points')->sortable(),
                TextColumn::make('state')->badge()
                    ->formatStateUsing($presentation->getStateLabel(...))
                    ->color($presentation->getBadgeColor(...)),
                IconColumn::make('purchase_hold')->label('Shop hold')->boolean(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])->filters([
                SelectFilter::make('gateway')->label(__('Payment gateway'))->options(self::getGatewayOptions(...)),
                SelectFilter::make('mode')->label(__('Payment mode'))
                    ->options(['live' => __('Live'), 'sandbox' => __('Sandbox')]),
                SelectFilter::make('state')->options($states),
                ShopTableFilters::numericId('buyer_id', __('LAAC account ID')),
                ShopTableFilters::createdAt(),
            ])->recordActions([
                ViewAction::make(),
                PointPaymentActions::reconcile(),
                PointPaymentActions::approve(),
                PointPaymentActions::restoreWonDispute(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $presentation = app(PointPaymentPresentation::class);
        $timelineLabel = 'Transaction timeline · latest 100 events';

        return $schema->components([
            TextEntry::make('id')->label('Payment ID')->copyable(),
            TextEntry::make('buyer_id')->label(__('LAAC account ID'))->url(self::getBuyerUrl(...)),
            TextEntry::make('gateway')->label(__('Payment gateway'))
                ->formatStateUsing(fn (string $state): string => $presentation->getGatewayLabel($state)),
            TextEntry::make('mode')->label(__('Payment mode'))
                ->formatStateUsing(fn (string $state): string => $presentation->getModeLabel($state)),
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('credited_at')->dateTime()->placeholder('—'),
            TextEntry::make('reversed_points'),
            TextEntry::make('refunded_amount')->formatStateUsing(fn (int $state, ShopPointPayment $record): string => PointPaymentPrice::format($state, $record->currency)),
            TextEntry::make('provider_session_id')->label(__('Provider session ID'))->copyable()->placeholder('—'),
            TextEntry::make('provider_payment_id')->label(__('Provider payment ID'))->copyable()->placeholder('—'),
            TextEntry::make('provider_charge_id')->label(__('Provider charge ID'))->copyable()->placeholder('—'),
            TextEntry::make('result_code')->placeholder('—'),
            RepeatableEntry::make('payment_timeline')->label($timelineLabel)
                ->extraAttributes([
                    'class' => 'laac-payment-timeline theme-scrollbar',
                    'tabindex' => 0,
                    'aria-label' => $timelineLabel,
                ])
                ->state(fn (ShopPointPayment $record): array => $record->events()->limit(100)->get()->toArray())
                ->schema([
                    TextEntry::make('created_at')->dateTime(),
                    TextEntry::make('type')->label('Event'),
                    TextEntry::make('result_code')->label('Result')->placeholder('—'),
                    TextEntry::make('provider_code')->label(__('Gateway error'))->placeholder('—'),
                    TextEntry::make('provider_event_id')->label(__('Provider event ID'))->copyable()->placeholder('—'),
                    TextEntry::make('provider_request_id')->label(__('Provider request ID'))->copyable()->placeholder('—'),
                    TextEntry::make('admin_user_id')->label('Admin ID')->placeholder('—'),
                    TextEntry::make('note')->placeholder('—'),
                ])->columns(3)->columnSpanFull(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPointPayments::route('/')];
    }

    /**
     * Include gateway identifiers from historical records even if their integrations are disabled.
     *
     * @return array<string, string>
     */
    private static function getGatewayOptions(): array
    {
        $presentation = app(PointPaymentPresentation::class);

        return ShopPointPayment::query()
            ->distinct()
            ->orderBy('gateway')
            ->pluck('gateway')
            ->mapWithKeys(fn (string $gateway): array => [$gateway => $presentation->getGatewayLabel($gateway)])
            ->all();
    }

    /** Keep historical buyer IDs visible and link to a surviving account when permitted. */
    private static function getBuyerUrl(ShopPointPayment $record): ?string
    {
        return $record->user_id === null ? null : PublicUserResource::getViewUrlForUserId($record->user_id);
    }
}
