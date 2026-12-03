<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Application\ItemShop\ShopCatalog;
use App\Application\ItemShop\ShopImages;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ViewModels\ShopCurrencyLabel;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\ItemShop\ShopOrder;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PublicItemShopController extends PublicThemeController
{
    /** Render the discoverable catalog and preserve the selected offer through login. */
    public function index(Request $request, ResolveThemeView $theme, ShopCatalog $catalog): View|RedirectResponse
    {
        abort_unless(config('item-shop.enabled'), 404);
        $offer = $request->query('offer');
        if ($request->user() === null && (! $catalog->isVisible(false) || is_string($offer))) {
            return redirect()->guest(public_route('login.show'));
        }

        return $this->renderThemePage($theme, 'shop.index', [
            'initialOffer' => is_string($offer) ? substr($offer, 0, 80) : null,
        ]);
    }

    /** Read this buyer's purchase history even after the storefront is closed. */
    public function history(Request $request, ResolveThemeView $theme, ShopPoints $points): View
    {
        /** @var User $user */
        $user = $request->user();

        return $this->renderThemePage($theme, 'shop.history', [
            'orders' => ShopOrder::query()
                ->where('user_id', $user->id)
                ->with('lines')
                ->latest()
                ->orderByDesc('id')
                ->paginate(8),
            'backUrl' => $this->backUrl($request, public_route('account.dashboard')),
            'pointBalance' => $points->getBalance($user->id),
            'currencyName' => app(ShopCurrencyLabel::class)->getName(),
        ]);
    }

    /** Serve catalog uploads without exposing the private storage path. */
    public function image(
        Request $request,
        string $image,
        ShopCatalog $catalog,
        ShopImages $images,
    ): StreamedResponse {
        abort_unless($catalog->isVisible($request->user() !== null), 404);

        return $images->respond($image);
    }
}
