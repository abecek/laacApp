<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Abstracts;

use App\Application\Content\PublicAnnouncementReader;
use App\Application\Content\PublicNavigationReader;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * @SuppressWarnings("PHPMD.NumberOfChildren")
 */
abstract class PublicThemeController extends Controller
{
    /**
     * Render a public theme page through the resolver so controllers never hardcode theme paths.
     *
     * @param  array<string, mixed>  $viewData
     */
    protected function renderThemePage(ResolveThemeView $themeViews, string $pageName, array $viewData = []): View
    {
        return view($themeViews->layout(), $this->themePageData($themeViews, $pageName, $viewData));
    }

    /**
     * Render a public theme page with a non-success HTTP status.
     *
     * @param  array<string, mixed>  $viewData
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    protected function renderThemePageResponse(
        ResolveThemeView $themeViews,
        string $pageName,
        array $viewData,
        int $status,
    ): Response {
        return response()->view(
            $themeViews->layout(),
            $this->themePageData($themeViews, $pageName, $viewData),
            $status,
        );
    }

    /**
     * Build the shared layout data for both normal and error responses.
     *
     * @param  array<string, mixed>  $viewData
     * @return array<string, mixed>
     */
    private function themePageData(ResolveThemeView $themeViews, string $pageName, array $viewData): array
    {
        return [
            ...$viewData,
            'publicNavigation' => app(PublicNavigationReader::class)->menus(auth()->check()),
            'publicAnnouncement' => app(PublicAnnouncementReader::class)->current(),
            'pageView' => $themeViews->page($pageName),
            'partialViews' => [
                'header' => $themeViews->partial('header'),
                'stickyTopbar' => $themeViews->partial('sticky-topbar'),
                'announcement' => $themeViews->partial('announcement'),
                'leftSidebar' => $themeViews->partial('left-sidebar'),
                'rightSidebar' => $themeViews->partial('right-sidebar'),
                'footer' => $themeViews->partial('footer'),
            ],
        ];
    }

    /**
     * Resolve a safe local Back target while preserving list pagination and filters when possible.
     */
    protected function backUrl(Request $request, string $fallbackUrl): string
    {
        $referer = $request->headers->get('referer');

        if ($referer === null || $referer === '') {
            return $fallbackUrl;
        }

        $refererHost = parse_url($referer, PHP_URL_HOST);
        $currentHost = $request->getHost();
        $refererPath = parse_url($referer, PHP_URL_PATH);

        if ($refererHost !== $currentHost || $refererPath === $request->getPathInfo()) {
            return $fallbackUrl;
        }

        return $referer;
    }
}
