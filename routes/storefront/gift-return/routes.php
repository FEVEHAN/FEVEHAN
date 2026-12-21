<?php

/*
|--------------------------------------------------------------------------
| Gift return: the gift's recipient changes or returns it from the gift
| receipt, without an account (GiftReturnController). Registered once per
| language (routes/web.php); the signed receipt page opens the way.
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Public\GiftReturnController;
use Illuminate\Support\Facades\Route;

Route::get(lp('hediye-fisi/iade', 'gift-receipt/return'), [GiftReturnController::class, 'create'])
    ->name('gift-return')
    ->kind('private');

Route::post(lp('hediye-fisi/iade', 'gift-receipt/return'), [GiftReturnController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('gift-return.store');
