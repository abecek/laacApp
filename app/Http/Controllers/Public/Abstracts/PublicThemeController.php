<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Abstracts;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Contracts\View\View;

abstract class PublicThemeController extends Controller
{
    /**
     * Render a public theme page through the resolver so controllers never hardcode theme paths.
     *
     * @param  array<string, mixed>  $viewData
     */
    protected function renderThemePage(ResolveThemeView $themeViews, string $pageName, array $viewData = []): View
    {
        return view($themeViews->layout(), [
            ...$viewData,
            'pageView' => $themeViews->page($pageName),
            'partialViews' => [
                'header' => $themeViews->partial('header'),
                'stickyTopbar' => $themeViews->partial('sticky-topbar'),
                'leftSidebar' => $themeViews->partial('left-sidebar'),
                'rightSidebar' => $themeViews->partial('right-sidebar'),
                'footer' => $themeViews->partial('footer'),
            ],
        ]);
    }
}
