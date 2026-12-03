<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\ItemShop\Payments\PointCheckoutQuote;
use App\Application\ItemShop\Payments\PointPackOffers;
use App\Application\ItemShop\Payments\PointPaymentGateways;
use App\Application\ItemShop\Payments\ReconcilePointPayment;
use App\Application\ItemShop\Payments\StartPointCheckout;
use App\Application\ItemShop\ViewModels\ShopCurrencyLabel;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * @SuppressWarnings("PHPMD.StaticAccess")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class PublicPointPaymentController extends PublicThemeController
{
    /** Render the current point packs with server-side quotes and independent checkout keys. */
    public function index(
        Request $request,
        ResolveThemeView $theme,
        PointPaymentGateways $gateways,
        PointPackOffers $offers,
    ): View {
        /** @var User $buyer */
        $buyer = $request->user();
        $available = $gateways->getAvailable($buyer->country_code);
        abort_if($available === [], 404);

        $packs = $offers->getCheckoutPacks($buyer->country_code, app()->getLocale(), $available);

        return $this->renderThemePage($theme, 'shop.point-packs', [
            'packs' => $packs,
            'currencyName' => app(ShopCurrencyLabel::class)->getName(),
            'gateways' => $available,
            'backUrl' => $this->backUrl($request, public_route('account.dashboard')),
        ]);
    }

    /** Open checkout for the authenticated buyer and redirect to the chosen provider. */
    public function checkout(Request $request, int $pack, StartPointCheckout $checkout): RedirectResponse
    {
        /** @var User $buyer */
        $buyer = $request->user();
        $input = $request->validate([
            'checkout_key' => ['required', 'uuid'],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'regex:/\A[a-z]{3}\z/'],
            'points' => ['required', 'integer', 'min:1'],
            'gateway' => ['required', 'string', 'regex:/\A[a-z][a-z0-9_]{0,39}\z/'],
            'mode' => ['required', 'in:sandbox,live'],
        ]);
        $quote = new PointCheckoutQuote(
            $input['checkout_key'],
            $input['gateway'],
            $input['mode'],
            (int) $input['amount'],
            (int) $input['points'],
            $input['currency'],
        );
        $url = $checkout->start($buyer, $pack, $quote);

        return $url === null ? redirect()->to(public_route('account.point-purchases')) : redirect()->away($url);
    }

    /** Preserve access after sales close and restrict checkout return references to this buyer. */
    public function history(
        Request $request,
        ResolveThemeView $theme,
        ReconcilePointPayment $reconcile,
    ): View {
        /** @var User $buyer */
        $buyer = $request->user();
        $reference = $request->query('payment');
        $payments = ShopPointPayment::query()->where('user_id', $buyer->id);
        $selected = is_string($reference) && Str::isUlid($reference) ? (clone $payments)->find($reference) : null;
        $leftCheckout = $request->query('checkout') === 'cancelled';
        if ($selected !== null) {
            $payments->orderByRaw('case when id = ? then 0 else 1 end', [$selected->id]);

            if (! $leftCheckout) {
                $reconcile->refreshPendingStatus($selected);
            }
        }

        $history = $payments->latest()->orderByDesc('id')->paginate(8)->appends([
            'payment' => $selected?->id,
            'checkout' => $selected !== null && $leftCheckout ? 'cancelled' : null,
        ]);

        return $this->renderThemePage($theme, 'shop.point-purchases', [
            'payments' => $history,
            'selected' => $selected,
            'leftCheckout' => $leftCheckout,
            'currencyName' => app(ShopCurrencyLabel::class)->getName(),
            'backUrl' => $this->backUrl($request, public_route('account.dashboard')),
        ]);
    }
}
