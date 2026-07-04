<?php

declare(strict_types=1);

use App\Http\Controllers\Public\PublicAccountDashboardController;
use App\Http\Controllers\Public\PublicAccountPasswordController;
use App\Http\Controllers\Public\PublicChangelogIndexController;
use App\Http\Controllers\Public\PublicChangelogShowController;
use App\Http\Controllers\Public\PublicEmailVerificationController;
use App\Http\Controllers\Public\PublicEmailVerificationResendController;
use App\Http\Controllers\Public\PublicHomeController;
use App\Http\Controllers\Public\PublicLoginController;
use App\Http\Controllers\Public\PublicLogoutController;
use App\Http\Controllers\Public\PublicNewsIndexController;
use App\Http\Controllers\Public\PublicNewsShowController;
use App\Http\Controllers\Public\PublicPasswordChangeController;
use App\Http\Controllers\Public\PublicPasswordChangeShowController;
use App\Http\Controllers\Public\PublicPasswordForgotController;
use App\Http\Controllers\Public\PublicPasswordForgotSubmitController;
use App\Http\Controllers\Public\PublicPasswordResetController;
use App\Http\Controllers\Public\PublicPasswordResetShowController;
use App\Http\Controllers\Public\PublicRegisterController;
use Illuminate\Support\Facades\Route;

Route::get('/', PublicHomeController::class)->name('home');
Route::get('/login', PublicLoginController::class)->middleware('guest')->name('login.show');
Route::post('/logout', PublicLogoutController::class)->middleware('auth')->name('logout');
Route::get('/register', PublicRegisterController::class)->middleware('guest')->name('register.show');
Route::get('/forgot-password', PublicPasswordForgotController::class)->middleware('guest')->name('password.request');
Route::post('/forgot-password', PublicPasswordForgotSubmitController::class)->middleware('guest')->name('password.email');
Route::get('/reset-password/{user}/{token}', PublicPasswordResetShowController::class)
    ->middleware('guest')
    ->name('password.reset');
Route::post('/reset-password/{user}/{token}', PublicPasswordResetController::class)
    ->middleware('guest')
    ->name('password.update');
Route::get('/account', PublicAccountDashboardController::class)->middleware('auth')->name('account.dashboard');
Route::get('/account/password', PublicAccountPasswordController::class)->middleware('auth')->name('account.password.edit');
Route::get('/account/password/confirm/{user}/{token}', PublicPasswordChangeShowController::class)
    ->name('account.password.confirm.show');
Route::post('/account/password/confirm/{user}/{token}', PublicPasswordChangeController::class)
    ->name('account.password.confirm');
Route::get('/verify-email/resend', PublicEmailVerificationResendController::class)
    ->middleware('guest')
    ->name('verification.resend.show');
Route::get('/verify-email/{user}/{token}', PublicEmailVerificationController::class)
    ->name('verification.verify');
Route::get('/news', PublicNewsIndexController::class)->name('news.index');
Route::get('/news/{slug}', PublicNewsShowController::class)->name('news.show');
Route::get('/changelog', PublicChangelogIndexController::class)->name('changelog.index');
Route::get('/changelog/{slug}', PublicChangelogShowController::class)->name('changelog.show');
