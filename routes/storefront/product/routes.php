<?php

/*
| Product area: the votes under the reviews, questions about a product and
| the wishlist's alert switches. Registered once per language
| (routes/web.php); lp('tr', 'en') gives the path. The product page itself
| lives in the root namespace (SlugController → ProductController); the
| wishlist, its sharing and the stock alert are in routes/storefront/shop.php.
*/

use App\Http\Controllers\Shop\ProductQuestionController;
use App\Http\Controllers\Shop\ReviewVoteController;
use App\Http\Controllers\Shop\WishlistController;
use Illuminate\Support\Facades\Route;

/* “Faydalı mı?” under a review (x-reviews :helpful-action). */
Route::post(lp('yorumlar/faydali', 'reviews/helpful'), ReviewVoteController::class)
    ->middleware('throttle:forms')
    ->name('review.helpful');

/* “Soru Sor”: a question about a product, published once answered. */
Route::post(lp('urun-sorusu', 'product-question'), [ProductQuestionController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('product-question.store');

/* The wishlist's “Size Haber Verelim” switches (price drops, restocks). */
Route::put(lp('favoriler/bildirimler', 'wishlist/notifications'), [WishlistController::class, 'notifications'])
    ->middleware(['auth', 'throttle:forms'])
    ->name('wishlist.notifications');
