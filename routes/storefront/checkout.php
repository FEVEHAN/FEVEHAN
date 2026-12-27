<?php

/*
| Cart, checkout, payment and order tracking. Personal: private, no-store.
| Registered once per language (routes/web.php).
*/

use App\Http\Controllers\Checkout\AddressLookupController;
use App\Http\Controllers\Checkout\CardProgramController;
use App\Http\Controllers\Checkout\CartController;
use App\Http\Controllers\Checkout\CheckoutController;
use App\Http\Controllers\Checkout\OrderTrackingController;
use App\Http\Controllers\Checkout\PaymentController;
use Illuminate\Support\Facades\Route;

Route::get(lp('sepet', 'cart'), [CartController::class, 'show'])->name('cart')->kind('private');
Route::post(lp('sepet', 'cart'), [CartController::class, 'update'])->name('cart.update');
Route::post(lp('sepet/indirim', 'cart/discount'), [CartController::class, 'discount'])->middleware('throttle:discount')->name('cart.discount');
Route::delete(lp('sepet/indirim', 'cart/discount'), [CartController::class, 'removeDiscount'])->name('cart.discount.remove');
Route::post(lp('sepet/puan', 'cart/points'), [CartController::class, 'points'])->name('cart.points');
Route::post(lp('sepet/hediye', 'cart/gift'), [CartController::class, 'gift'])->name('cart.gift');
Route::get(lp('sepet/cekmece', 'cart/drawer'), [CartController::class, 'drawer'])->name('cart.drawer');

Route::get(lp('odeme', 'checkout'), [CheckoutController::class, 'show'])->name('checkout')->kind('private');
Route::post(lp('odeme', 'checkout'), [CheckoutController::class, 'store'])->middleware('throttle:forms')->name('checkout.store');
Route::get(lp('odeme/3d-secure', 'checkout/3d-secure'), [PaymentController::class, 'threeDs'])->name('payment-3ds')->kind('private');
Route::post(lp('odeme/3d-secure/donus/{provider}', 'checkout/3d-secure/return/{provider}'), [PaymentController::class, 'callback'])->name('payment.callback');
Route::get(lp('odeme/basarisiz', 'checkout/failed'), [PaymentController::class, 'failed'])->name('payment-failed')->kind('private');
Route::get(lp('odeme/tamamlandi/{order}', 'checkout/complete/{order}'), [CheckoutController::class, 'complete'])->name('order-confirmation')->kind('private');
Route::post(lp('odeme/tamamlandi/{order}/sifre', 'checkout/complete/{order}/password'), [CheckoutController::class, 'setPassword'])->name('order-confirmation.password');
Route::post(lp('odeme/tamamlandi/{order}/ek-urun', 'checkout/complete/{order}/add-on'), [PaymentController::class, 'addOn'])->middleware('throttle:forms')->name('order-confirmation.add-on');
/* The card's programme and instalment counts from its first digits (js/modules/fields.js). */
Route::get(lp('odeme/taksit', 'checkout/instalments'), CardProgramController::class)->middleware('throttle:30,1')->name('card-program')->kind('data');
Route::get(lp('odeme/{order}', 'checkout/{order}'), [PaymentController::class, 'pay'])->name('order-pay')->kind('private');
Route::post(lp('odeme/{order}', 'checkout/{order}'), [PaymentController::class, 'retry'])->name('order-pay.store');

Route::get(lp('siparis-takip', 'order-tracking'), [OrderTrackingController::class, 'show'])->name('order-tracking')->kind('private');

/* Address picker data and "Konumumu Kullan" (decision 0106). */
/* Paths as js/modules/address.js asks for them: {endpoint}/provinces.json, {endpoint}/district/<id>.json. */
Route::get(lp('adres/provinces.json', 'address/provinces.json'), [AddressLookupController::class, 'provinces'])->name('address.provinces')->kind('data');
Route::get(lp('adres/district/{district}.json', 'address/district/{district}.json'), [AddressLookupController::class, 'district'])->where('district', '[0-9]{1,9}')->name('address.district')->kind('data');
Route::get(lp('adres/konum', 'address/locate'), [AddressLookupController::class, 'locate'])->middleware('throttle:locate')->name('address.locate');
