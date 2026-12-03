<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\ItemShop\ShopPoints;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopBalanceAdjustment
{
    /** Build the audited adjustment dialog for the ledger or one specific account. */
    public static function make(?User $buyer = null): Action
    {
        return Action::make('adjust')
            ->label(__('Adjust balance'))
            ->modalSubmitActionLabel(__('Save'))
            ->visible(fn (): bool => ($buyer === null || (bool) config('item-shop.enabled'))
                && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::ShopPointsAdjust))
            ->schema([
                ...($buyer === null ? [
                    TextInput::make('account')->label(__('LAAC account ID'))->integer()->minValue(1)->required(),
                ] : []),
                TextInput::make('difference')->label(__('Point adjustment'))
                    ->integer()->minValue(-1_000_000_000)->maxValue(1_000_000_000)->required()
                    ->helperText(__('Enter a positive amount to credit points or a negative amount to remove points.')),
                TextInput::make('reason')->label(__('Reason'))->maxLength(500)->required(),
            ])
            ->action(function (array $data, Schema $schema) use ($buyer): void {
                self::adjust($data, $schema, $buyer);
            })
            ->successNotificationTitle(__('Point balance adjusted'));
    }

    /**
     * @param  array{account?: int|string, difference: int|string, reason: string}  $data
     *
     * @throws ValidationException When the adjustment cannot be applied.
     */
    private static function adjust(array $data, Schema $schema, ?User $buyer): void
    {
        abort_if($buyer !== null && ! config('item-shop.enabled'), 403);
        $permissions = app(AdminPermissionChecker::class);
        $actor = $permissions->currentAdminUser();
        abort_unless($actor !== null && $permissions->can($actor, AdminPermissionKey::ShopPointsAdjust), 403);

        $statePath = $schema->getStatePath();
        $buyer ??= User::query()->find((int) $data['account']);
        if ($buyer === null) {
            throw ValidationException::withMessages([$statePath.'.account' => __('LAAC account not found.')]);
        }

        $difference = (int) $data['difference'];
        if ($difference === 0) {
            throw ValidationException::withMessages([$statePath.'.difference' => __('Enter a non-zero adjustment.')]);
        }

        $reason = trim($data['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages([$statePath.'.reason' => __('validation.required', [
                'attribute' => __('Reason'),
            ])]);
        }

        try {
            app(ShopPoints::class)->record(
                $buyer->id,
                'adjust',
                $difference,
                0,
                adminId: $actor->id,
                reason: $reason,
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([$statePath.'.difference' => $exception->getMessage()]);
        }
    }
}
