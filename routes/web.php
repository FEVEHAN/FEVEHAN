<?php

use App\Domain\Seo\IndexNow;
use App\Domain\Seo\Sitemap;
use App\Http\Controllers\Admin\AdminLocaleController;
use App\Http\Controllers\Admin\PrintDocumentController;
use App\Http\Controllers\Admin\ShipmentLabelController;
use App\Http\Controllers\Dev\FakeBankController;
use App\Http\Controllers\Dev\MailPreviewController;
use App\Http\Controllers\Dev\StyleguideController;
use App\Http\Controllers\Security\CspReportController;
use App\Http\Controllers\Seo\FeedController;
use App\Http\Controllers\Seo\LlmsController;
use App\Http\Controllers\Seo\ManifestController;
use App\Http\Controllers\Seo\RobotsController;
use App\Http\Controllers\Seo\SecurityTxtController;
use App\Http\Controllers\Seo\ServiceWorkerController;
use App\Http\Controllers\Seo\SitemapController;
use App\Http\Controllers\Shop\SlugController;
use App\Support\Localization\Locales;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Storefront: the URL plan (decision 0058, design-system/src/routes.py)
|--------------------------------------------------------------------------
|
| Every file under routes/storefront/ is registered twice: Turkish with no
| prefix and plain route names, English under /en/ with "en." names. One
| name serves both languages: route('contact') is /iletisim/ or
| /en/contact/ by the page's language (LocalizedUrlGenerator). Paths are
| written with lp('türkçe', 'english'). The root namespace (products,
| categories, scents) is resolved last, from the slugs table.
|
*/

Locales::group(function (string $locale): void {
    require __DIR__.'/storefront/shop.php';
    require __DIR__.'/storefront/content.php';
    require __DIR__.'/storefront/checkout.php';
    require __DIR__.'/storefront/auth.php';
    require __DIR__.'/storefront/account.php';

    /* Area files added later (routes/storefront/<area>/*.php): reviews, forms, wishlist … */
    foreach (glob(__DIR__.'/storefront/*/*.php') ?: [] as $file) {
        require $file;
    }

    /* Root namespace: /amber-ve-sedir/, /mum/, /mum/kokulu-mum/, /amber-ve-sedir-kokusu/. */
    Route::get('{slug}/{child?}', SlugController::class)
        ->where('slug', '(?!(?:'.implode('|', array_diff(Locales::known(), [Locales::DEFAULT])).'|admin|livewire|filament|storage|build|up|horizon|design|assets|js|css)(?:/|$))[a-z0-9]+(?:-[a-z0-9]+)*')
        ->where('child', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('slug')
        ->kind('public');

    /* A category's filters as words: /oda-kokusu/ciceksi/en-cok-650-tl/ (FilterPath). */
    Route::get('{slug}/{child}/{rest}', SlugController::class)
        ->where('slug', '(?!(?:'.implode('|', array_diff(Locales::known(), [Locales::DEFAULT])).'|admin|livewire|filament|storage|build|up|horizon|design|assets|js|css)(?:/|$))[a-z0-9]+(?:-[a-z0-9]+)*')
        ->where('child', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->where('rest', '[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*')
        ->name('slug.filters')
        ->kind('public');
});

/*
|--------------------------------------------------------------------------
| Generated files (docs/20-architecture/20-seo-geo.md)
|--------------------------------------------------------------------------
*/

/* Generated files carry no session or cookies (cacheable by any proxy). */
Route::withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    AddQueuedCookiesToResponse::class,
])->group(function (): void {
    Route::get('robots.txt', RobotsController::class)->name('robots');
    /* A sitemap of its own per language, under the language's prefix: its index (/sitemap.xml, /en/sitemap.xml) and one file per group (/sitemap-pages.xml, /en/sitemap-pages.xml). */
    foreach (Locales::known() as $code) {
        Route::get(Sitemap::indexPath($code), [SitemapController::class, 'index'])
            ->defaults('locale', $code)
            ->name($code === Locales::DEFAULT ? 'sitemap.index' : 'sitemap.'.$code.'.index');
        Route::get(Locales::prefix($code).'sitemap-{name}.xml', [SitemapController::class, 'show'])
            ->defaults('locale', $code)
            ->where('name', '(?:'.implode('|', array_keys(Sitemap::GROUPS)).')(?:-[0-9]+)?')
            ->name($code === Locales::DEFAULT ? 'sitemap.show' : 'sitemap.'.$code.'.show');
    }
    /* The service worker and each language's manifest are built when asked for (App\Domain\Seo\WebApp): nothing is written into public/. */
    Route::get('sw.js', ServiceWorkerController::class)->name('service-worker');
    Route::get('manifest.webmanifest', [ManifestController::class, 'show'])->name('manifest.default');
    Route::get('manifest.{locale}.webmanifest', [ManifestController::class, 'show'])->whereIn('locale', array_diff(Locales::known(), [Locales::DEFAULT]))->name('manifest');
    Route::get('.well-known/security.txt', SecurityTxtController::class)->name('security-txt');
    Route::get('.well-known/change-password', fn () => redirect()->route('account-security', [], 302))->name('change-password');
    Route::get('llms.txt', [LlmsController::class, 'index'])->name('llms');
    Route::get('llms-full.txt', [LlmsController::class, 'full'])->name('llms.full');
    Route::post('csp-report', CspReportController::class)->middleware('throttle:60,1')->name('csp.report');
    Route::get('feeds/products-{locale}.{format}', FeedController::class)->whereIn('locale', Locales::known())->whereIn('format', ['xml', 'csv', 'json'])->name('feed');
    /* After the named files above: the IndexNow key is any other <key>.txt. */
    Route::get('{key}.txt', function (string $key) {
        abort_unless(IndexNow::key() === $key, 404);

        return response($key, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    })->where('key', '[A-Za-z0-9-]{8,128}')->name('indexnow-key');
});

/* The parcel label the team prints (panel staff only). */
Route::post('admin/language/{locale}', AdminLocaleController::class)->middleware(['auth'])->whereIn('locale', (array) config('shop.panel_languages'))->name('admin-locale');
Route::get('admin/shipments/{shipment}/label', ShipmentLabelController::class)->middleware(['auth'])->name('shipment-label');

/* The documents the team prints: packing list (A5), gift note and gift receipt (A6), return form (A4). */
Route::middleware(['auth'])->prefix('admin/print')->name('print.')->group(function (): void {
    Route::get('packing-list', [PrintDocumentController::class, 'packingList'])->name('packing-list');
    Route::get('gift-note/{order:id}', [PrintDocumentController::class, 'giftNote'])->name('gift-note');
    Route::get('gift-receipt/{order:id}', [PrintDocumentController::class, 'giftReceipt'])->name('gift-receipt');
    Route::get('return/{return:id}', [PrintDocumentController::class, 'returnForm'])->name('return');
});

/* The styleguide of the design system (noindex; 404 in production). */
Route::get('design/{path?}', StyleguideController::class)->where('path', '.*')->withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    AddQueuedCookiesToResponse::class,
])->name('styleguide');

/* The fake gateway's bank page (payments.fake.bank_page); 404 otherwise. */
if (! app()->isProduction()) {
    Route::get('_fake-bank', FakeBankController::class)->name('dev.fake-bank');
}

/* E-mail previews, local development only: /_mail/ lists them, /_mail/<name> and /_mail/<name>.txt. */
if (app()->isLocal()) {
    Route::get('_mail', [MailPreviewController::class, 'index'])->name('dev.mail');
    Route::get('_mail/{template}', [MailPreviewController::class, 'show'])->where('template', '[a-z0-9-]+(\.txt)?')->name('dev.mail.show');
}
