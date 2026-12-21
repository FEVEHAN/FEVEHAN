<?php

/*
| Account: after-sales forms the GET pages of account.php post but it does
| not name. Registered once per language with the area files
| (routes/web.php).
*/

use App\Http\Controllers\Account\ReturnController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix(lp('hesabim', 'account'))->group(function (): void {
    /* İadelerim › “Boş Kap Gönder”: a free pickup of empty jars (loyalty.container points each). */
    Route::post(lp('iadeler/bos-kap', 'returns/empty-jars'), [ReturnController::class, 'emptyJars'])->middleware('throttle:forms')->name('returns.empty-jars');
});
