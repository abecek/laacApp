<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Domain\Auth\PublicUserStatus;
use App\Domain\ItemShop\ShopOrderState;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\ItemShop\ShopOrder;
use App\Models\ItemShop\ShopProduct;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class CheckoutShopOrder
{
    public function __construct(
        private DatabaseManager $database,
        private ShopCatalog $catalog,
        private ShopRecipients $recipients,
        private ShopPoints $points,
        private ShopAvailability $availability,
    ) {}

    /**
     * Atomically record an immutable buyer-approved order and reserve its points.
     *
     * @throws ValidationException When checkout data, ownership, availability or the quote has changed.
     * @throws Throwable
     */
    public function buy(
        User $user,
        int $productId,
        ?int $characterId,
        int $quantity,
        string $revision,
        string $key,
    ): ShopOrder {
        $this->assertBuyer($user);
        if (! Str::isUuid($key) || $quantity < 1 || $quantity > 20) {
            throw ValidationException::withMessages(['checkout' => __('This purchase is no longer available.')]);
        }

        $operations = $this->availability->getOperations();

        return $this->database->connection('app')->transaction(function () use (
            $user, $productId, $characterId, $quantity, $revision, $key, $operations,
        ): ShopOrder {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->assertBuyer($user);
            $previous = ShopOrder::query()->where('user_id', $user->id)->where('checkout_key', $key)->first();
            if ($previous !== null) {
                return $previous;
            }

            [$product, $price] = $this->getConfirmedProduct($productId, $quantity, $revision, $operations);
            $account = $this->recipients->getAccount($user);
            $recipient = $this->getRecipient($product, $account, $characterId);
            assert($account instanceof UserGameAccountLink);

            return $this->createOrder($user, $product, $account, $recipient, $price, $quantity, $key);
        }, 3);
    }

    /** @throws ValidationException When writes are closed or the account cannot make purchases. */
    private function assertBuyer(User $user): void
    {
        if (! $this->catalog->isVisible(true) || $user->status !== PublicUserStatus::Active
            || ! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['checkout' => __('This purchase is no longer available.')]);
        }
    }

    /**
     * @param  list<string>  $operations
     * @return array{ShopProduct, int}
     *
     * @throws ValidationException When the confirmed offer is unavailable or has changed.
     */
    private function getConfirmedProduct(int $id, int $quantity, string $revision, array $operations): array
    {
        $product = ShopProduct::query()->lockForUpdate()->find($id);
        if ($product === null || ! $this->availability->isSaleable($product, $operations)
            || ($quantity !== 1 && ! $product->type->isRepeatable())) {
            throw ValidationException::withMessages(['checkout' => __('This purchase is no longer available.')]);
        }
        $price = $this->catalog->getPrice($product);
        if (! hash_equals($this->catalog->getRevision($product, $price), $revision)) {
            throw ValidationException::withMessages(['checkout' => __('The offer changed. Review it again.')]);
        }

        return [$product, $price];
    }

    /**
     * Validate the linked account and resolve a character only for character-targeted offers.
     *
     * @throws ValidationException When the buyer has no eligible account or required character.
     */
    private function getRecipient(
        ShopProduct $product,
        ?UserGameAccountLink $account,
        ?int $characterId,
    ): ?GameCharacter {
        if (! $product->type->requiresCharacter()) {
            if ($account === null) {
                throw ValidationException::withMessages([
                    'checkout' => __('Link a game account before buying Premium Time.'),
                ]);
            }

            return null;
        }

        $recipient = $account === null ? null : $this->recipients->forAccount($account)->find($characterId);
        if ($recipient === null) {
            throw ValidationException::withMessages(['character' => __('Select an eligible character.')]);
        }

        return $recipient;
    }

    /** Save the quoted product, price and the source identity without relying on mutable display names. */
    private function createOrder(
        User $user,
        ShopProduct $product,
        UserGameAccountLink $account,
        ?GameCharacter $character,
        int $price,
        int $quantity,
        string $key,
    ): ShopOrder {
        $order = ShopOrder::query()->create([
            'id' => (string) Str::ulid(),
            'user_id' => $user->id,
            'checkout_key' => $key,
            ...$account->only(['server_key', 'driver_key', 'driver_profile']),
            'account_id' => $account->external_account_id,
            'character_id' => $character?->external_character_id,
            'character_name' => $character?->name,
            'locale' => app()->getLocale(),
            'town_id' => $product->type->isParcel() ? (int) config('item-shop.town_id') : null,
            'points' => $price * $quantity,
            'state' => ShopOrderState::Pending,
        ]);
        $order->lines()->create([
            'shop_product_id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type,
            'quantity' => $quantity,
            'unit_price' => $price,
            'definition' => $product->definition,
        ]);
        $this->points->record($user->id, 'reserve', 0, $order->points, $order->id);

        return $order;
    }
}
