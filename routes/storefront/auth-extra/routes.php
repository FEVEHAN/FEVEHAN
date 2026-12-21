<?php

/*
| Sign-in and account security: the pages and forms auth.php and
| account.php do not name. Registered once per language with the area
| files (routes/web.php).
*/

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasskeyController;
use Illuminate\Support\Facades\Route;

/*
 * An e-mail link that no longer works (link-expired): the page, and its
 * form that sends a fresh link (the same answer for every address).
 */
Route::get(lp('e-posta-baglantisi', 'email-link'), [EmailVerificationController::class, 'expired'])->name('link-expired')->kind('private');
Route::post(lp('e-posta-baglantisi', 'email-link'), [EmailVerificationController::class, 'resend'])->middleware('throttle:password-reset')->name('link-expired.store');

Route::middleware('auth')->group(function (): void {
    /* A signed-in customer asks for the verification link again (Hesap Bilgilerim). */
    Route::post(lp('e-posta-dogrula', 'verify-email'), [EmailVerificationController::class, 'send'])->middleware('throttle:resend')->name('verification.send');

    Route::prefix(lp('hesabim', 'account'))->group(function (): void {
        /* Hesap Bilgilerim › "Veri Kopyası İste": the KVKK copy is prepared and e-mailed. */
        Route::post(lp('veri-kopyasi', 'data-export'), [ProfileController::class, 'requestExport'])->middleware('throttle:forms')->name('data-export.store');

        /* Güvenlik: two-step verification (Domain\Auth\TwoFactor) and passkeys (Domain\Auth\WebAuthn). */
        Route::prefix(lp('guvenlik', 'security'))->group(function (): void {
            Route::get(lp('sifre-dogrula', 'confirm-password'), [ConfirmPasswordController::class, 'show'])->name('password.confirm')->kind('private');
            Route::post(lp('sifre-dogrula', 'confirm-password'), [ConfirmPasswordController::class, 'store'])->middleware('throttle:login')->name('password.confirm.store');
            Route::post(lp('iki-adim/baslat', 'two-factor/start'), [TwoFactorController::class, 'start'])->middleware('throttle:forms')->name('two-factor.start');
            Route::post(lp('iki-adim/vazgec', 'two-factor/cancel'), [TwoFactorController::class, 'cancel'])->middleware('throttle:forms')->name('two-factor.cancel');
            Route::post(lp('iki-adim/onayla', 'two-factor/confirm'), [TwoFactorController::class, 'confirm'])->middleware('throttle:code')->name('two-factor.confirm');
            Route::post(lp('iki-adim/kodlari-yenile', 'two-factor/regenerate'), [TwoFactorController::class, 'regenerate'])->middleware('throttle:code')->name('two-factor.regenerate');
            Route::post(lp('iki-adim/kapat', 'two-factor/disable'), [TwoFactorController::class, 'disable'])->middleware('throttle:code')->name('two-factor.disable');
            Route::post(lp('gecis-anahtari/secenekler', 'passkey/options'), [PasskeyController::class, 'options'])->middleware('throttle:forms')->name('passkey.options');
            Route::post(lp('gecis-anahtari', 'passkey'), [PasskeyController::class, 'store'])->middleware('throttle:forms')->name('passkey.store');
            Route::delete(lp('gecis-anahtari/{passkey}', 'passkey/{passkey}'), [PasskeyController::class, 'destroy'])->middleware('throttle:forms')->name('passkey.destroy');
        });
    });
});
