<?php

declare(strict_types=1);

namespace App\Filament\Resources\PointPayments;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\Payments\PointPaymentGateways;
use App\Application\ItemShop\Payments\PointPaymentJournal;
use App\Application\ItemShop\Payments\ReconcilePointPayment;
use App\Application\ItemShop\Payments\RestoreWonPointPayment;
use App\Application\ItemShop\Payments\SettlePointPayment;
use App\Application\ItemShop\ViewModels\PointPaymentPresentation;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\ItemShop\ShopPointPayment;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") Connect payment actions to authorization and verified settlement.
 */
final class PointPaymentActions
{
    public static function reconcile(): Action
    {
        return Action::make('reconcile')
            ->label(fn (?ShopPointPayment $record): string => $record === null
                ? __('Reconcile payment')
                : __('Reconcile with :gateway', [
                    'gateway' => app(PointPaymentPresentation::class)->getGatewayLabel($record->gateway),
                ]))
            ->requiresConfirmation()
            ->visible(self::canReconcile(...))
            ->action(function (ShopPointPayment $record): void {
                $adminId = self::getAdminId($record);
                app(PointPaymentJournal::class)->record($record, 'admin_reconciliation', adminId: $adminId);
                if (app(ReconcilePointPayment::class)->run($record->id)) {
                    Notification::make()->title(__('Payment checked against the gateway'))->success()->send();

                    return;
                }
                self::notifyPending();
            });
    }

    public static function approve(): Action
    {
        return Action::make('approvePartialRefund')->label('Apply partial refund to points')
            ->visible(fn (ShopPointPayment $record): bool => self::canReconcile($record)
                && in_array($record->result_code, ['partial_refund', 'partial_refund_balance'], true))
            ->requiresConfirmation()
            ->modalDescription('Reclaim the proportional number of points for the confirmed refund.')
            ->schema([Textarea::make('note')->label('Review note')->required()->maxLength(500)])
            ->action(function (ShopPointPayment $record, array $data): void {
                self::applyPartial($record, $data['note']);
            });
    }

    public static function restoreWonDispute(): Action
    {
        return Action::make('restoreWonDispute')
            ->label(__('Restore points after won dispute'))
            ->visible(fn (ShopPointPayment $record): bool => self::canReconcile($record)
                && $record->result_code === RestoreWonPointPayment::REVIEW_CODE)
            ->requiresConfirmation()
            ->modalDescription(__('Verify the won dispute with the gateway and restore the paid portion of the pack.'))
            ->schema([Textarea::make('note')->label(__('Review note'))->required()->maxLength(500)])
            ->action(function (ShopPointPayment $record, array $data): void {
                $adminId = self::getAdminId($record);
                try {
                    $restored = app(ReconcilePointPayment::class)->restoreWonDispute(
                        $record->id,
                        $adminId,
                        $data['note'],
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->title(__('Could not restore points'))
                        ->body($exception->validator->errors()->first())->warning()->send();

                    return;
                }

                if ($restored) {
                    Notification::make()->title(__('Dispute resolved'))->success()->send();

                    return;
                }

                self::notifyPending();
            });
    }

    /** Verify the provider state again before allowing an operator to change the wallet. */
    private static function applyPartial(ShopPointPayment $record, string $note): void
    {
        $adminId = self::getAdminId($record);
        $amount = $record->refunded_amount;
        if (! app(ReconcilePointPayment::class)->run($record->id)) {
            self::notifyPending();

            return;
        }

        try {
            app(SettlePointPayment::class)->approvePartial($record->id, $adminId, $note, $amount);
        } catch (ValidationException) {
            Notification::make()->title('The payment changed during review')->warning()->send();

            return;
        }
        if ($record->refresh()->result_code === 'partial_refund_balance') {
            Notification::make()->title('The available point balance cannot cover the reversal')->warning()->send();

            return;
        }
        Notification::make()->title('Partial refund reconciled')->success()->send();
    }

    private static function canReconcile(ShopPointPayment $record): bool
    {
        return app(PointPaymentGateways::class)->get($record->gateway) !== null
            && PointPaymentResource::canViewAny()
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopPointPaymentsReconcile);
    }

    private static function getAdminId(ShopPointPayment $record): int
    {
        $admin = app(AdminPermissionChecker::class)->currentAdminUser();
        abort_unless($admin !== null && self::canReconcile($record), 403);

        return $admin->id;
    }

    private static function notifyPending(): void
    {
        Notification::make()->title(__('Payment reconciliation is still pending'))
            ->body('Check the transaction timeline and try again.')->warning()->send();
    }
}
