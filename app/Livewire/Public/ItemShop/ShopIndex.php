<?php

declare(strict_types=1);

namespace App\Livewire\Public\ItemShop;

use App\Application\ItemShop\CheckoutShopOrder;
use App\Application\ItemShop\ShopAvailability;
use App\Application\ItemShop\ShopCatalog;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ShopPurchaseAccess;
use App\Application\ItemShop\ViewModels\ShopConfirmation;
use App\Domain\Auth\PublicUserStatus;
use App\Models\ItemShop\ShopProduct;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ShopIndex extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public string $revision = '';

    #[Locked]
    public string $checkoutKey = '';

    #[Locked]
    public bool $confirmationOpen = false;

    #[Locked]
    public ?int $quotedTownId = null;

    public ?int $character = null;

    public ?int $quantity = 1;

    public function mount(?string $initialOffer = null): void
    {
        $user = auth()->user();
        if ($initialOffer !== null && $user instanceof User && app(ShopPurchaseAccess::class)->canBuy($user)) {
            $product = app(ShopCatalog::class)->getVisibleProducts()->where('sku', $initialOffer)->first();
            if ($product !== null && $product->state === 'active') {
                $this->review($product->id);
            }
        }
    }

    /** Open the shared dialog with a fresh server-calculated quote. */
    public function review(int $productId): void
    {
        $this->resetErrorBag();
        $this->requireBuyer();
        $product = ShopProduct::query()->where('state', 'active')->findOrFail($productId);
        $catalog = app(ShopCatalog::class);
        $this->productId = $product->id;
        $this->revision = $catalog->getRevision($product, $catalog->getPrice($product));
        $this->checkoutKey = (string) Str::uuid();
        $this->character = null;
        $this->quantity = 1;
        $this->confirmationOpen = true;
    }

    public function updatedCharacter(): void
    {
        $this->resetValidation('character');
    }

    public function closeConfirmation(): void
    {
        $this->resetErrorBag();
        $this->confirmationOpen = false;
        $this->productId = null;
    }

    /** Submit the server-priced order and refresh a stale quote without charging it. */
    public function confirm(CheckoutShopOrder $checkout, ShopCatalog $catalog): void
    {
        $buyer = $this->requireBuyer();
        abort_unless($this->confirmationOpen && $this->productId !== null, 404);
        $this->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        try {
            $checkout->buy($buyer, $this->productId, $this->character, (int) $this->quantity,
                $this->revision, $this->checkoutKey, $this->quotedTownId);
        } catch (ValidationException $exception) {
            $product = ShopProduct::query()->find($this->productId);
            if ($product !== null) {
                $this->revision = $catalog->getRevision($product, $catalog->getPrice($product));
            }
            throw $exception;
        }

        session()->flash('status', __('Your order was accepted for delivery.'));
        $this->redirect(public_route('account.purchases'));
    }

    public function render(
        ShopCatalog $catalog,
        ShopAvailability $availability,
        ShopConfirmation $confirmation,
        ShopPoints $points,
        ShopPurchaseAccess $access,
    ): View {
        $user = auth()->user();
        abort_unless($catalog->isVisible($user instanceof User), 404);
        $product = $this->confirmationOpen ? ShopProduct::query()->find($this->productId) : null;
        $quote = $confirmation->get($product, $user, $this->character);
        $this->quotedTownId = $quote['townId'];

        $operations = $availability->getStorefrontOperations();

        return view('livewire.public.item-shop.shop-index', [
            'products' => $catalog->getVisibleProducts()->paginate(18),
            'operations' => $operations ?? [],
            'isGameUnavailable' => $operations === null,
            'catalog' => $catalog,
            'availability' => $availability,
            'reviewed' => $product,
            ...$quote,
            'balance' => $user instanceof User ? $points->getBalance($user->id) : null,
            'canPurchase' => $user instanceof User && $access->canBuy($user),
            'purchaseNotice' => $user instanceof User && $user->status === PublicUserStatus::Suspended
                ? __(ShopPurchaseAccess::SUSPENDED_MESSAGE)
                : null,
        ]);
    }

    private function requireBuyer(): User
    {
        $user = auth()->user();
        abort_unless(config('item-shop.enabled') && $user instanceof User, 403);
        app(ShopPurchaseAccess::class)->assertCanBuy($user, 'checkout', 'Verify your account to purchase.');

        return $user;
    }
}
