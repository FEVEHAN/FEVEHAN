<?php

namespace App\Domain\Catalog;

use App\Enums\GiftOccasion;
use App\Enums\ProductType;
use App\Enums\SortOption;
use App\Models\Category;
use App\Models\ScentFamily;
use App\Models\SlugRedirect;
use Illuminate\Support\Str;

/**
 * A category's filters as words in its address:
 * /oda-kokusu/ciceksi-ve-taze/en-cok-650-tl/stoktakiler/once-en-ucuz/.
 *
 * Writing and reading live here, so they cannot drift apart. The words are
 * the page's language (the family's slug, the labels, lang/*.json), the
 * price names its currency (prices are filtered in lira), and one choice
 * has one address: the segments keep a fixed order (family, type, room,
 * burn time, occasion, price, stock, order, page) and so do the values in
 * a segment. A filter that is not chosen is not written.
 */
final class FilterPath
{
    /** The query names the filter form sends; the listing answers them with the address in words. */
    public const QUERY = ['family', 'type', 'room', 'burn', 'occasion', 'price', 'in_stock', 'sort', 'page'];

    private const GROUPS = ['family', 'type', 'room', 'burn', 'occasion'];

    /** @param  array<string, mixed>  $state  family, type, room, burn, occasion (lists), min, max (lira), in_stock, sort, page */
    public static function url(Category $category, array $state): string
    {
        $segments = self::segments($state);

        return route('collection', $category).($segments === [] ? '' : implode('/', $segments).'/');
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    public static function segments(array $state): array
    {
        $segments = [];

        foreach (self::vocabulary() as $group => $words) {
            $chosen = array_map('strval', (array) ($state[$group] ?? []));
            $said = array_keys(array_filter($words, fn (string $value): bool => in_array($value, $chosen, true)));

            if ($said !== []) {
                $segments[] = implode(self::and(), $said);
            }
        }

        $min = $state['min'] ?? null;
        $max = $state['max'] ?? null;

        if ($min !== null || $max !== null) {
            $key = match (true) {
                $min !== null && $max !== null => __(':min-:max-:unit'),
                $max !== null => __('en-cok-:price-:unit'),
                default => __('en-az-:price-:unit'),
            };
            $segments[] = strtr($key, [':min' => (string) $min, ':max' => (string) $max, ':price' => (string) ($max ?? $min), ':unit' => __('tl')]);
        }

        if (! empty($state['in_stock'])) {
            $segments[] = __('stoktakiler');
        }

        $sort = $state['sort'] ?? null;

        if ($sort instanceof SortOption && $sort !== SortOption::Featured) {
            $segments[] = self::sorts()[$sort->value];
        }

        if ((int) ($state['page'] ?? 1) > 1) {
            $segments[] = strtr(__('sayfa-:page'), [':page' => (string) (int) $state['page']]);
        }

        return $segments;
    }

    /**
     * The segments as the form's query parameters; null when one of them
     * says nothing (the address does not exist).
     *
     * @param  list<string>  $segments
     * @return array<string, mixed>|null
     */
    public static function parse(array $segments): ?array
    {
        $parameters = [];
        $vocabulary = self::vocabulary();
        $sorts = array_flip(self::sorts());

        foreach ($segments as $segment) {
            if ($segment === __('stoktakiler')) {
                $parameters['in_stock'] = '1';
            } elseif (isset($sorts[$segment])) {
                $parameters['sort'] = $sorts[$segment];
            } elseif (($price = self::match($segment, __(':min-:max-:unit'))) !== null) {
                $parameters['price'] = $price;
            } elseif (($price = self::match($segment, __('en-cok-:price-:unit'))) !== null) {
                $parameters['price'] = ['max' => $price['price']];
            } elseif (($price = self::match($segment, __('en-az-:price-:unit'))) !== null) {
                $parameters['price'] = ['min' => $price['price']];
            } elseif (($page = self::match($segment, __('sayfa-:page'))) !== null) {
                $parameters['page'] = $page['page'];
            } else {
                $found = false;

                foreach ($vocabulary as $group => $words) {
                    $values = self::values($segment, $words);

                    if ($values !== null) {
                        $parameters[$group] = array_merge($parameters[$group] ?? [], $values);
                        $found = true;
                        break;
                    }
                }

                /* A renamed scent keeps its shared filter addresses: the old word still reads (and redirects). */
                if (! $found && ($value = self::formerFamily($segment)) !== null) {
                    $parameters['family'][] = $value;
                    $found = true;
                }

                if (! $found) {
                    return null;
                }
            }
        }

        return $parameters;
    }

    private static function formerFamily(string $word): ?string
    {
        $family = SlugRedirect::resolve($word, app()->getLocale());

        return $family instanceof ScentFamily ? (string) $family->key?->value : null;
    }

    /** @return array<string, array<string, string>> group => [word in the address => filter value], in the form's order */
    private static function vocabulary(): array
    {
        $locale = app()->getLocale();
        $words = array_fill_keys(self::GROUPS, []);

        /* One read of the families per request: a list page writes many addresses. */
        $families = request()->attributes->get('filter_families') ?? ScentFamily::query()->orderBy('sort')->get();
        request()->attributes->set('filter_families', $families);

        foreach ($families as $family) {
            $words['family'][$family->slugFor($locale)] = (string) $family->key?->value;
        }

        foreach (ProductType::cases() as $type) {
            $words['type'][Str::slug($type->label(), '-', $locale)] = $type->value;
        }

        $words['room'] = [__('kucuk-oda') => 'small', __('orta-oda') => 'medium', __('buyuk-oda') => 'large'];
        $words['burn'] = [__('kisa-yanma') => 'short', __('orta-yanma') => 'medium', __('uzun-yanma') => 'long'];

        foreach (GiftOccasion::cases() as $occasion) {
            $words['occasion'][strtr(__(':occasion-hediyesi'), [':occasion' => Str::slug($occasion->label(), '-', $locale)])] = $occasion->value;
        }

        return $words;
    }

    /** @return array<string, string> sort value => word */
    private static function sorts(): array
    {
        return [
            SortOption::BestSelling->value => __('once-cok-satanlar'),
            SortOption::Newest->value => __('once-yeniler'),
            SortOption::PriceAsc->value => __('once-en-ucuz'),
            SortOption::PriceDesc->value => __('once-en-pahali'),
            SortOption::RatingDesc->value => __('once-en-begenilen'),
        ];
    }

    private static function and(): string
    {
        return '-'.__('ve').'-';
    }

    /**
     * "ciceksi-ve-taze" → [floral, fresh]; null when a part is not one of
     * the words (a word may itself hold "ve", so words are matched whole).
     *
     * @param  array<string, string>  $words
     * @return list<string>|null
     */
    private static function values(string $segment, array $words): ?array
    {
        if (isset($words[$segment])) {
            return [$words[$segment]];
        }

        foreach ($words as $word => $value) {
            $head = $word.self::and();

            if (str_starts_with($segment, $head) && ($rest = self::values(substr($segment, strlen($head)), $words)) !== null) {
                return [$value, ...$rest];
            }
        }

        return null;
    }

    /** @return array<string, string>|null the numbers a price or page segment names */
    private static function match(string $segment, string $template): ?array
    {
        $pattern = preg_quote($template, '#');

        foreach (['min', 'max', 'price', 'page'] as $name) {
            $pattern = str_replace('\\:'.$name, '(?<'.$name.'>\d{1,7})', $pattern);
        }

        $pattern = str_replace('\\:unit', preg_quote(__('tl'), '#'), $pattern);

        return preg_match('#^'.$pattern.'$#', $segment, $found) === 1
            ? array_filter($found, is_string(...), ARRAY_FILTER_USE_KEY)
            : null;
    }
}
