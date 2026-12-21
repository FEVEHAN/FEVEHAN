<?php

namespace App\Domain\Content\Pages;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Stockists (design-system/src/pages_services.py › stockists; decision
 * 0097): the authorised shops by city. The list is the panel setting
 * `stockists` (cities, each with its shops); there is none until one is
 * entered there. Text that differs by language (city, shop
 * name, hours) is {"tr": …, "en": …}; the address stays as written.
 */
class StockistsPage implements ContentPage
{
    /** @return array{cities: list<array<string, mixed>>} */
    public function data(Request $request): array
    {
        return ['cities' => self::cities()];
    }

    /**
     * The shops by city in the page's language; a city without shops is left out.
     *
     * @return list<array{key: string, name: string, count: string, shops: list<array<string, mixed>>}>
     */
    public static function cities(): array
    {
        $cities = array_values((array) Setting::get('stockists'));

        return array_values(array_filter(array_map(self::city(...), $cities), fn (array $city): bool => $city['shops'] !== []));
    }

    /**
     * Every shop in one list, each with its city, its key (the city's key
     * and the Turkish name: the same in both languages), its page and
     * whether orders can be collected there (pickup).
     *
     * @return list<array<string, mixed>>
     */
    public static function shops(): array
    {
        return array_merge(...array_column(self::cities(), 'shops'), ...[[]]);
    }

    /** A shop's address word: the city's key and the Turkish name, the same in both languages. */
    public static function shopKey(string $cityKey, string $turkishName): string
    {
        return rtrim(substr(Str::slug($cityKey.' '.$turkishName, '-', 'tr'), 0, 60), '-');
    }

    /** A shop's page stands in the root namespace (/<key>/), resolved by SlugController. */
    public static function url(string $key): string
    {
        return route('slug', ['slug' => $key]);
    }

    /** @return list<string> the address words the shops hold, so nothing else takes one */
    public static function keys(): array
    {
        $keys = [];

        foreach ((array) Setting::get('stockists') as $city) {
            foreach ((array) ($city['shops'] ?? []) as $shop) {
                $name = $shop['name'] ?? '';
                $keys[] = self::shopKey((string) ($city['key'] ?? ''), (string) (is_array($name) ? ($name['tr'] ?? '') : $name));
            }
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $city
     * @return array{key: string, name: string, count: string, shops: list<array<string, mixed>>}
     */
    private static function city(array $city): array
    {
        $cityName = self::localized($city['name'] ?? '');
        $shops = array_map(function (array $shop) use ($city, $cityName): array {
            $address = (string) ($shop['address'] ?? '');
            $turkish = self::localized($shop['name'] ?? '', 'tr');
            $key = self::shopKey((string) $city['key'], $turkish);

            return [
                'key' => $key,
                'url' => self::url($key),
                'city' => $cityName,
                'name' => self::localized($shop['name'] ?? ''),
                'address' => $address,
                'hours' => self::localized($shop['hours'] ?? ''),
                'directions' => self::directions($turkish, $address),
                'phone' => (string) ($shop['phone'] ?? ''),
                'phone_text' => (string) ($shop['phone_text'] ?? ''),
                'pickup' => (bool) ($shop['pickup'] ?? false),
            ];
        }, array_values((array) ($city['shops'] ?? [])));

        return [
            'key' => (string) $city['key'],
            'name' => $cityName,
            'count' => trans_choice(':count mağaza', count($shops), ['count' => number_text(count($shops))]),
            'shops' => $shops,
        ];
    }

    /**
     * Google Maps search for the shop, as the design system builds it:
     * the name and the address, spaces as "+", commas dropped.
     */
    private static function directions(string $name, string $address): string
    {
        return 'https://www.google.com/maps/search/?api=1&query='.str_replace([' ', ','], ['+', ''], trim($name.' '.$address));
    }

    /** A setting text: one per language ({"tr": …, "en": …}) or the same in both. */
    private static function localized(mixed $value, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return is_array($value) ? (string) ($value[$locale] ?? $value['tr'] ?? reset($value)) : (string) $value;
    }
}
