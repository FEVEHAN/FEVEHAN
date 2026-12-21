<?php

/*
| Sign-in, registration, password and e-mail links. Private.
| Registered once per language (routes/web.php).
*/

use App\Http\Controllers\Auth\ActivateAccountController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginCodeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get(lp('giris', 'login'), [LoginController::class, 'show'])->name('login')->kind('private');
    Route::post(lp('giris', 'login'), [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get(lp('giris/kod', 'login/code'), [LoginCodeController::class, 'show'])->name('verify-code')->kind('private');
    Route::post(lp('giris/kod', 'login/code'), [LoginCodeController::class, 'store'])->middleware('throttle:code')->name('verify-code.store');
    Route::post(lp('giris/kod/tekrar', 'login/code/resend'), [LoginCodeController::class, 'resend'])->middleware('throttle:resend')->name('verify-code.resend');
    Route::get(lp('giris/dogrulama', 'login/verify'), [TwoFactorChallengeController::class, 'show'])->name('two-factor')->kind('private');
    Route::post(lp('giris/dogrulama', 'login/verify'), [TwoFactorChallengeController::class, 'store'])->middleware('throttle:code')->name('two-factor.store');
    Route::post(lp('giris/gecis-anahtari/secenekler', 'login/passkey/options'), [PasskeyController::class, 'loginOptions'])->middleware('throttle:forms')->name('passkey.login-options');
    Route::post(lp('giris/gecis-anahtari', 'login/passkey'), [PasskeyController::class, 'login'])->middleware('throttle:login')->name('passkey.login');
    Route::get(lp('kayit', 'register'), [RegisterController::class, 'show'])->name('register')->kind('private');
    Route::post(lp('kayit', 'register'), [RegisterController::class, 'store'])->middleware('throttle:forms')->name('register.store');
    Route::get(lp('sifremi-unuttum', 'forgot-password'), [PasswordController::class, 'request'])->name('forgot-password')->kind('private');
    Route::post(lp('sifremi-unuttum', 'forgot-password'), [PasswordController::class, 'email'])->middleware('throttle:password-reset')->name('forgot-password.store');
    Route::get(lp('sifre-yenile', 'reset-password'), [PasswordController::class, 'reset'])->name('reset-password')->kind('private');
    Route::post(lp('sifre-yenile', 'reset-password'), [PasswordController::class, 'update'])->name('reset-password.store');
});

Route::get(lp('e-posta-dogrula', 'verify-email'), EmailVerificationController::class)->name('email-verified')->kind('private');
Route::get(lp('hesap-etkinlestir', 'activate-account'), [ActivateAccountController::class, 'show'])->name('activate-account')->kind('private');
Route::post(lp('hesap-etkinlestir', 'activate-account'), [ActivateAccountController::class, 'store'])->name('activate-account.store');

Route::post(lp('cikis', 'logout'), [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
