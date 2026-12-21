<?php

namespace App\Domain\Content\Pages\Concerns;

use App\Models\Setting;

/**
 * The packages of a service page with what the panel changed: the page keeps
 * its own list (which packages exist, their keys and form values) and the
 * setting only changes each one's texts, price and star by id
 * (İçerik › Hizmet Sayfaları). Texts are stored as {tr, en} and
 * come out in the page's language; items as {tr: [...], en: [...]}.
 */
trait ResolvesPackages
{
    /**
     * @param  list<array<string, mixed>>  $defaults
     * @return list<array<string, mixed>>
     */
    protected static function resolvePackages(array $defaults, string $setting): array
    {
        $stored = collect((array) Setting::get($setting))->filter(fn (mixed $item): bool => is_array($item))->keyBy('id');
        $locale = app()->getLocale();
        $text = fn (mixed $value, string $fallback): string => is_array($value) ? (string) (($value[$locale] ?? null) ?: ($value['tr'] ?? $fallback)) : $fallback;

        return array_map(function (array $package) use ($stored, $text, $locale): array {
            $own = $stored->get($package['id']);

            if ($own === null) {
                return $package;
            }

            $items = $own['items'][$locale] ?? $own['items']['tr'] ?? null;

            return [
                ...$package,
                'title' => $text($own['title'] ?? null, $package['title']),
                'eyebrow' => $text($own['eyebrow'] ?? null, $package['eyebrow']),
                'price' => array_key_exists('price', $own) ? (is_numeric($own['price']) ? (int) $own['price'] : null) : $package['price'],
                'items' => is_array($items) && $items !== [] ? array_values(array_map('strval', $items)) : $package['items'],
                'featured' => (bool) ($own['featured'] ?? $package['featured']),
            ];
        }, $defaults);
    }
}
