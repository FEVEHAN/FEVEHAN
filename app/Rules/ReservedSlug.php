<?php

namespace App\Rules;

use App\Domain\Content\Pages\StockistsPage;
use App\Support\Localization\Locales;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * A root-namespace slug (product, category, scent) may not take a word the
 * application needs (design-system/src/routes.py › RESERVED) nor the first
 * segment of a registered page (/iletisim/, /en/contact/, legal pages …);
 * otherwise the page and the product would fight for one address.
 */
class ReservedSlug implements ValidationRule
{
    /** routes.py › RESERVED: system paths and the section prefixes of both languages. */
    public const RESERVED = [
        'en', 'admin', 'api', 'livewire', 'filament', 'storage', 'build', 'assets', 'media', 'css', 'js', 'fonts',
        'sitemap.xml', 'robots.txt', 'llms.txt', 'llms-full.txt', 'sw.js', 'manifest.webmanifest', 'favicon.ico',
        'blog', 'notalar', 'hesabim', 'odeme', 'sepet', 'arama', 'giris', 'kayit', 'cikis', 'favoriler',
        'siparis-takip', 'degerlendir', 'sifremi-unuttum', 'sifre-yenile', 'e-posta-dogrula', 'hesap-etkinlestir',
        'e-posta-tercihleri', 'hediye-kartiniz', 'cevrimdisi', 'magaza', 'shop', 'urun', 'urunler', 'kategori',
        'koleksiyonlar', 'yasal', 'sayfa', 'etiket', 'marka', 'en-yeniler', 'cok-satanlar', 'davet',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::isReserved($value)) {
            $fail(__('“:slug” adresi sitenin bir sayfasına ayrılmış; başka bir adres yazın.', ['slug' => $value]));
        }
    }

    public static function isReserved(string $slug): bool
    {
        $slug = Str::lower(trim($slug, '/'));

        return in_array($slug, self::RESERVED, true) || in_array($slug, self::routeSegments(), true) || in_array($slug, StockistsPage::keys(), true);
    }

    /**
     * First path segment of every registered page, in both languages
     * (the English routes are read after their /en/ prefix).
     *
     * @return array<int, string>
     */
    public static function routeSegments(): array
    {
        $segments = array_fill_keys(Locales::known(), true);

        /** @var RoutingRoute $route */
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $parts = explode('/', trim($route->uri(), '/'));

            if (Locales::isKnown($parts[0]) && $parts[0] !== Locales::DEFAULT) {
                array_shift($parts);
            }

            $first = $parts[0] ?? '';

            if ($first !== '' && ! str_starts_with($first, '{')) {
                $segments[$first] = true;
            }
        }

        return array_keys($segments);
    }
}
