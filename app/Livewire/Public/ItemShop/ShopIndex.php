<?php

declare(strict_types=1);

namespace App\Livewire\Public\ItemShop;

use App\Application\ItemShop\CheckoutShopOrder;
use App\Application\ItemShop\ShopAvailability;
use App\Application\ItemShop\ShopCatalog;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ShopRecipients;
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

    public ?int $character = null;

    public ?int $quantity = 1;

    public function mount(?string $initialOffer = null): void
    {
        $user = auth()->user();
        if ($initialOffer !== null && $user instanceof User && $this->isBuyer($user)) {
            $product = app(ShopCatalog::class)->getVisibleProducts()->where('sku', $initialOffer)->first();
            if ($product !== null && $product->state === 'active') {
                $this->review($product->id);
            }
        }
    }

    /** Open the shared dialog with a fresh server-calculated quote. */
    public function review(int $productId): void
    {
        $this->requireBuyer();
        $product = ShopProduct::query()->where('state', 'active')->findOrFail($productId);
        $catalog = app(ShopCatalog::class);
        $this->resetErrorBag();
        $this->productId = $product->id;
        $this->revision = $catalog->getRevision($product, $catalog->getPrice($product));
        $this->checkoutKey = (string) Str::uuid();
        $this->character = null;
        $this->quantity = 1;
        $this->confirmationOpen = true;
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
                $this->revision, $this->checkoutKey);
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
        ShopRecipients $recipients,
        ShopPoints $points,
    ): View {
        $user = auth()->user();
        abort_unless($catalog->isVisible($user instanceof User), 404);
        $product = $this->confirmationOpen ? ShopProduct::query()->find($this->productId) : null;

        return view('livewire.public.item-shop.shop-index', [
            'products' => $catalog->getVisibleProducts()->paginate(18),
            'operations' => $availability->getOperations(),
            'currencyName' => $catalog->getCurrencyName(),
            'catalog' => $catalog,
            'availability' => $availability,
            'reviewed' => $product,
            'characters' => $product?->type->requiresCharacter() && $user instanceof User
                ? $recipients->forUser($user) : [],
            'balance' => $user instanceof User ? $points->getBalance($user->id) : null,
            'canPurchase' => $user instanceof User && $this->isBuyer($user),
        ]);
    }

    private function isBuyer(User $user): bool
    {
        return $user->status === PublicUserStatus::Active && $user->hasVerifiedEmail();
    }

    private function requireBuyer(): User
    {
        $user = auth()->user();
        abort_unless(config('item-shop.enabled') && $user instanceof User && $this->isBuyer($user), 403);

        return $user;
    }
}
