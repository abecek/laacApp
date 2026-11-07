<?php

declare(strict_types=1);

namespace Tests\Unit;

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

    public function test_it_falls_back_to_the_main_theme_when_child_view_is_missing(): void
    {
        config(['themes.public.active' => 'child']);

        $themeViewResolver = $this->app->make(ThemeViewResolverInterface::class);

        $this->assertSame('themes.main.pages.home', $themeViewResolver->resolvePageView('home'));
    }

    public function test_it_rejects_unsafe_view_names(): void
    {
        $themeViewResolver = $this->app->make(ThemeViewResolverInterface::class);

        $this->expectException(InvalidArgumentException::class);

        $themeViewResolver->resolvePageView('../home');
    }
}
