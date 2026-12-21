<?php

/*
| Checkout: the forms checkout.php does not name. Registered once per
| language with the area files (routes/web.php).
*/

use App\Http\Controllers\Checkout\OrderTrackingController;
use Illuminate\Support\Facades\Route;

/* Guest order tracking: the order number with the e-mail or phone; the answer on the page (PRG). */
Route::post(lp('siparis-takip', 'order-tracking'), [OrderTrackingController::class, 'lookup'])->middleware('throttle:tracking')->name('order-tracking.lookup');
