<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Domain\Auth\PublicUserStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopPurchaseAccess
{
    public const string SUSPENDED_MESSAGE = 'Your account is suspended. You cannot buy points or shop items.';

    public function canBuy(User $buyer): bool
    {
        return $buyer->status === PublicUserStatus::Active && $buyer->hasVerifiedEmail();
    }

    /** @throws ValidationException When the public account cannot start a purchase. */
    public function assertCanBuy(User $buyer, string $field, string $unavailableMessage): void
    {
        if ($buyer->status === PublicUserStatus::Suspended) {
            throw ValidationException::withMessages([$field => __(self::SUSPENDED_MESSAGE)]);
        }

        if (! $this->canBuy($buyer)) {
            throw ValidationException::withMessages([$field => __($unavailableMessage)]);
        }
    }
}
