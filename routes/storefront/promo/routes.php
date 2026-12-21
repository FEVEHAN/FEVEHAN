<?php

/*
| Promo: the forms the promo pages post that shop.php does not name.
| Registered once per language with the area files (routes/web.php).
*/

use App\Http\Controllers\Shop\ReviewController;
use Illuminate\Support\Facades\Route;

/* Reviews › "Faydalı mı?": the vote posts to the page's own address and comes back to the review (303). */
Route::post(lp('yorumlar', 'reviews'), [ReviewController::class, 'helpful'])->middleware('throttle:forms')->name('reviews.helpful');
