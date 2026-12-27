<?php

/*
| Account: earnings and what is kept for the customer (coupons, cards,
| stock alerts). The GET pages and their main forms are in account.php;
| these are the forms those pages post that it does not name. Registered
| once per language with the area files (routes/web.php).
*/

use App\Http\Controllers\Account\LoyaltyController;
use App\Http\Controllers\Account\OrderGiftCardController;
use App\Http\Controllers\Account\PaymentMethodController;
use App\Http\Controllers\Account\StockAlertController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix(lp('hesabim', 'account'))->group(function (): void {
    /* Coupons › "Kod Ekle": a code from an e-mail or a campaign, kept with its last day. */
    Route::post(lp('kuponlar', 'coupons'), [LoyaltyController::class, 'storeCoupon'])->middleware('throttle:discount')->name('coupons.store');

    /* Saved cards: "Varsayılan Yap" on a card (x-pay-card posts here), the gift card code. */
    Route::post(lp('kartlar/{card}/varsayilan', 'cards/{card}/default'), [PaymentMethodController::class, 'makeDefault'])->name('payment-methods.default');
    Route::post(lp('kartlar/hediye-karti', 'cards/gift-card'), [PaymentMethodController::class, 'redeemGiftCard'])->middleware('throttle:discount')->name('payment-methods.gift-card');

    /* An order's gift card that has not gone out yet: the recipient's name, e-mail address and the send day. */
    Route::post(lp('siparisler/{order}/hediye-karti/{giftCard}', 'orders/{order}/gift-card/{giftCard}'), [OrderGiftCardController::class, 'update'])->whereNumber('giftCard')->name('order-gift-card.update');

    /*
     * A stock alert's row form posts "Bildirimi Kaldır" here; its "Sepete
     * Ekle" button posts the same form to cart.add (formaction), so the
     * form cannot carry a DELETE method field.
     */
    Route::post(lp('stok-bildirimleri/{alert}', 'stock-alerts/{alert}'), [StockAlertController::class, 'destroy'])->name('stock-alerts.remove');
});
