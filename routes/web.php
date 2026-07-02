<?php

declare(strict_types=1);

use App\Application\Content\ListPublicPosts;
use App\Application\Theme\ResolveThemeView;
use Illuminate\Support\Facades\Route;

Route::get('/', function (ResolveThemeView $themeViews, ListPublicPosts $listPublicPosts) {
    return view($themeViews->layout(), [
        'latestNewsPosts' => $listPublicPosts->publishedNews(),
        'pageView' => $themeViews->page('home'),
        'partialViews' => [
            'header' => $themeViews->partial('header'),
            'stickyTopbar' => $themeViews->partial('sticky-topbar'),
            'leftSidebar' => $themeViews->partial('left-sidebar'),
            'rightSidebar' => $themeViews->partial('right-sidebar'),
            'footer' => $themeViews->partial('footer'),
        ],
    ]);
})->name('home');
