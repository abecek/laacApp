<?php

declare(strict_types=1);

use App\Application\Theme\ResolveThemeView;
use Illuminate\Support\Facades\Route;

Route::get('/', function (ResolveThemeView $themeViews) {
    return view($themeViews->layout(), [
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
