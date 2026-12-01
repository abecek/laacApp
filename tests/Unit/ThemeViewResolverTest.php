<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Theme\ResolveThemeView;
use App\Domain\Theme\Contracts\ThemeViewResolverInterface;
use InvalidArgumentException;
use Tests\TestCase;

class ThemeViewResolverTest extends TestCase
{
    public function test_it_resolves_the_main_theme_home_page(): void
    {
        $themeViewResolver = $this->app->make(ThemeViewResolverInterface::class);

        $this->assertSame('themes.main.pages.home', $themeViewResolver->resolvePageView('home'));
    }

    public function test_harbor_resolves_its_layout_and_inherits_pages_and_pagination(): void
    {
        config(['themes.public.active' => 'harbor']);
        $publicViews = $this->app->make(ResolveThemeView::class);

        $this->assertSame('harbor', $publicViews->activeTheme());
        $this->assertSame('themes.harbor.layouts.app', $publicViews->layout());
        $this->assertSame('themes.harbor.partials.header', $publicViews->partial('header'));
        $this->assertSame('themes.main.pages.home', $publicViews->page('home'));
        $this->assertSame('themes.main.partials.content.body', $publicViews->named('partials.content.body'));
        $this->assertSame('themes.main.pagination.simple', $publicViews->named('pagination.simple'));
    }

    public function test_it_uses_the_main_theme_when_the_configured_theme_is_unavailable(): void
    {
        config(['themes.public.active' => 'slate']);
        $publicViews = $this->app->make(ResolveThemeView::class);

        $this->assertSame('main', $publicViews->activeTheme());
        $this->assertSame('themes.main.layouts.app', $publicViews->layout());
    }

    public function test_it_rejects_unsafe_view_names(): void
    {
        $themeViewResolver = $this->app->make(ThemeViewResolverInterface::class);

        $this->expectException(InvalidArgumentException::class);

        $themeViewResolver->resolvePageView('../home');
    }
}
