<?php

/*
| Shop: home, campaigns, gifts, scent notes, scent finder, search, wishlist.
| Registered once per language (routes/web.php); lp('tr', 'en') gives the path.
| Products, categories and scents live in the root namespace (SlugController).
*/

use App\Http\Controllers\Shop\CampaignController;
use App\Http\Controllers\Shop\CartActionController;
use App\Http\Controllers\Shop\CompareController;
use App\Http\Controllers\Shop\CorporateGiftController;
use App\Http\Controllers\Shop\CurrencyController;
use App\Http\Controllers\Shop\GiftCardController;
use App\Http\Controllers\Shop\GiftGuideController;
use App\Http\Controllers\Shop\HomeController;
use App\Http\Controllers\Shop\NewsletterController;
use App\Http\Controllers\Shop\OutletController;
use App\Http\Controllers\Shop\ReviewController;
use App\Http\Controllers\Shop\ScentController;
use App\Http\Controllers\Shop\ScentFamilyController;
use App\Http\Controllers\Shop\ScentFinderController;
use App\Http\Controllers\Shop\ScentNoteController;
use App\Http\Controllers\Shop\SearchController;
use App\Http\Controllers\Shop\StockAlertController;
use App\Http\Controllers\Shop\WishlistController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home')->kind('public');

/* The old all-categories page answers 301 to the home page (decision 0133). */
Route::permanentRedirect(lp('magaza', 'shop'), lp('/', '/en/'));

/* The currency menu (language dialog): stored in the session, 303 back. */
Route::post(lp('para-birimi', 'currency'), CurrencyController::class)->name('locale.currency');

Route::get(lp('hediye-rehberi', 'gift-guide'), GiftGuideController::class)->name('gift-guide')->kind('public');
Route::get(lp('kampanyalar', 'offers'), [CampaignController::class, 'index'])->name('campaigns')->kind('public');
Route::get(lp('kampanyalar/{campaign}', 'offers/{campaign}'), [CampaignController::class, 'show'])->name('campaign')->kind('public');
Route::get(lp('indirim', 'sale'), OutletController::class)->name('outlet')->kind('public');
Route::get(lp('kurumsal-hediye', 'corporate-gifts'), [CorporateGiftController::class, 'show'])->name('corporate-gifts')->kind('public');
Route::post(lp('kurumsal-hediye', 'corporate-gifts'), [CorporateGiftController::class, 'store'])->middleware('throttle:forms')->name('corporate-gifts.store');
Route::get(lp('hediye-karti-bakiye', 'gift-card-balance'), [GiftCardController::class, 'balance'])->name('gift-card-balance')->kind('public');
Route::post(lp('hediye-karti-bakiye', 'gift-card-balance'), [GiftCardController::class, 'check'])->middleware('throttle:discount')->name('gift-card-balance.check');
Route::get(lp('yorumlar', 'reviews'), ReviewController::class)->name('reviews')->kind('public');
Route::get(lp('bulten', 'newsletter'), [NewsletterController::class, 'show'])->name('newsletter')->kind('public');
Route::post(lp('bulten', 'newsletter'), [NewsletterController::class, 'store'])->middleware('throttle:newsletter')->name('newsletter.store');
Route::get(lp('bulten/onay', 'newsletter/confirm'), [NewsletterController::class, 'confirm'])->name('newsletter-confirm')->kind('private');

Route::get(lp('koku-bulucu', 'scent-finder'), [ScentFinderController::class, 'show'])->name('scent-finder')->kind('public');
Route::get(lp('koku-bulucu/sonuc', 'scent-finder/result'), [ScentFinderController::class, 'result'])->name('scent-finder-result')->kind('private');

Route::get(lp('koku-koleksiyonlari', 'scent-collections'), ScentController::class)->name('scents')->kind('public');
Route::get(lp('kokular', 'scents'), [ScentFamilyController::class, 'index'])->name('scent-families')->kind('public');
Route::get(lp('notalar', 'notes'), [ScentNoteController::class, 'index'])->name('scent-notes')->kind('public');

Route::get(lp('arama', 'search'), [SearchController::class, 'show'])->name('search')->kind('private');
Route::get(lp('arama/dizin.json', 'search/index.json'), [SearchController::class, 'index'])->name('search-index')->kind('data');
Route::post(lp('arama/temizle', 'search/clear'), [SearchController::class, 'clear'])->name('search.clear');

Route::get(lp('karsilastir', 'compare'), [CompareController::class, 'index'])->name('compare')->kind('private');
Route::post(lp('karsilastir', 'compare'), [CompareController::class, 'store'])->name('compare.store');

Route::get(lp('favoriler', 'wishlist'), [WishlistController::class, 'index'])->name('wishlist')->kind('private');
Route::post(lp('favoriler', 'wishlist'), [WishlistController::class, 'toggle'])->name('wishlist.toggle');
Route::post(lp('favoriler/paylas', 'wishlist/share'), [WishlistController::class, 'share'])->name('wishlist.share');
Route::delete(lp('favoriler/paylas', 'wishlist/share'), [WishlistController::class, 'unshare'])->name('wishlist.unshare');
Route::get(lp('favoriler/paylasilan', 'wishlist/shared'), [WishlistController::class, 'shared'])->name('shared-wishlist')->kind('private');

Route::post(lp('stok-bildirimi', 'stock-alert'), [StockAlertController::class, 'store'])->middleware('throttle:forms')->name('stock-alert.store');

/* Add to cart from any product form (data-add-to-cart posts here in the background). */
Route::post(lp('sepet/ekle', 'cart/add'), [CartActionController::class, 'add'])->name('cart.add');
