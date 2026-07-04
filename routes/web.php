<?php

declare(strict_types=1);

use App\Http\Controllers\Public\PublicChangelogIndexController;
use App\Http\Controllers\Public\PublicChangelogShowController;
use App\Http\Controllers\Public\PublicEmailVerificationController;
use App\Http\Controllers\Public\PublicEmailVerificationResendController;
use App\Http\Controllers\Public\PublicHomeController;
use App\Http\Controllers\Public\PublicLoginController;
use App\Http\Controllers\Public\PublicLogoutController;
use App\Http\Controllers\Public\PublicNewsIndexController;
use App\Http\Controllers\Public\PublicNewsShowController;
use App\Http\Controllers\Public\PublicRegisterController;
use Illuminate\Support\Facades\Route;

Route::get('/', PublicHomeController::class)->name('home');
Route::get('/login', PublicLoginController::class)->middleware('guest')->name('login.show');
Route::post('/logout', PublicLogoutController::class)->middleware('auth')->name('logout');
Route::get('/register', PublicRegisterController::class)->middleware('guest')->name('register.show');
Route::get('/verify-email/resend', PublicEmailVerificationResendController::class)
    ->middleware('guest')
    ->name('verification.resend.show');
Route::get('/verify-email/{user}/{token}', PublicEmailVerificationController::class)
    ->name('verification.verify');
Route::get('/news', PublicNewsIndexController::class)->name('news.index');
Route::get('/news/{slug}', PublicNewsShowController::class)->name('news.show');
Route::get('/changelog', PublicChangelogIndexController::class)->name('changelog.index');
Route::get('/changelog/{slug}', PublicChangelogShowController::class)->name('changelog.show');
