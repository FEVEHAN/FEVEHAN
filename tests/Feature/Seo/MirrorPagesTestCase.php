<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\SeoCache;
use App\Http\Middleware\MarkdownMirror;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pages of their own for the mirror and llms.txt tests, so they do not
 * depend on the shop's views: a public page in both languages, a personal
 * page, a public address in another state (no canonical link) and a
 * permanent redirect. The Markdown mirror middleware is pushed onto the
 * kernel as bootstrap/app.php registers it (global).
 */
abstract class MirrorPagesTestCase extends TestCase
{
    use RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        SeoCache::listen();
        $this->app->make(Kernel::class)->pushMiddleware(MarkdownMirror::class);

        Route::middleware(['web', 'storefront', 'locale:tr'])->group(function (): void {
            Route::get('assets/seo-test/ayna/deneme', fn () => response(self::turkishPage()))->name('mirror-test')->kind('public');
            Route::get('assets/seo-test/ayna/gizli', fn () => response(self::page('Gizli Sayfa', 'Kişisel.', null, '<h1>Gizli Sayfa</h1>')))->name('mirror-private')->kind('private');
            Route::get('assets/seo-test/ayna/durum', fn () => response(self::page('Durum', 'Boş sonuç.', null, '<h1>Durum</h1>')))->name('mirror-state')->kind('public');
            Route::get('assets/seo-test/ayna/eski', fn () => redirect('/assets/seo-test/ayna/deneme/', 301))->name('mirror-moved')->kind('public');
        });

        Route::middleware(['web', 'storefront', 'locale:en'])->prefix('en')->name('en.')->group(function (): void {
            Route::get('assets/seo-test/mirror/test', fn () => response(self::page('Test Page', 'Test page description.', shop_url('en/assets/seo-test/mirror/test/'), '<h1>Test Page</h1><p>Body.</p>')))->name('mirror-test')->kind('public');
        });
    }

    /** The Turkish test page: links of every kind and whether the visitor is signed in. */
    protected static function turkishPage(): string
    {
        $root = request()->getSchemeAndHttpHost();
        $visitor = auth()->check() ? 'Üye' : 'Ziyaretçi';

        return self::page('Deneme Sayfası', 'Deneme sayfasının açıklaması.', shop_url('assets/seo-test/ayna/deneme/'), <<<HTML
            <h1>Deneme Sayfası</h1>
            <p>Giriş metni <a href="/hakkimizda/">Hakkımızda</a> sayfasına bağlanır.</p>
            <p><a href="{$root}/kargo-ve-iade/#iade">Kargo ve İade</a> · <a href="/assets/seo-test/ayna/deneme/">Bu sayfa</a> · <a href="#bolum">Bölüm</a> · <a href="/assets/belge.pdf">PDF</a> · <a href="https://example.org/x">Dış</a> · <a href="/mum/?type[]=candle">Filtre</a></p>
            <a class="button" href="#form">Teklif İste</a>
            <p>Durum: {$visitor}</p>
            HTML);
    }

    protected static function turkishMarkdown(): string
    {
        return "# Deneme Sayfası\n\n> Deneme sayfasının açıklaması.\n\nKaynak: <".shop_url('assets/seo-test/ayna/deneme/').">\n\n"
            .'Giriş metni [Hakkımızda]('.shop_url('hakkimizda/').") sayfasına bağlanır.\n\n"
            .'[Kargo ve İade]('.shop_url('kargo-ve-iade/').') · Bu sayfa · Bölüm · PDF · [Dış](https://example.org/x) · Filtre'."\n\n"
            ."Durum: Ziyaretçi\n";
    }

    protected static function englishMarkdown(): string
    {
        return "# Test Page\n\n> Test page description.\n\nSource: <".shop_url('en/assets/seo-test/mirror/test/').">\n\nBody.\n";
    }

    protected static function page(string $title, string $description, ?string $canonical, string $main): string
    {
        $link = $canonical !== null ? '<link rel="canonical" href="'.e($canonical).'">' : '';

        return '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>'.e($title).' · '.e(config('shop.brand')).'</title>'
            .'<meta name="description" content="'.e($description).'">'.$link.'</head>'
            .'<body><nav class="breadcrumb"><a href="/">Ana Sayfa</a></nav><main id="main">'.$main.'</main></body></html>';
    }
}
