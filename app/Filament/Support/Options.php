<?php

namespace App\Filament\Support;

use App\Domain\Catalog\SearchText;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Illuminate\Database\Eloquent\Model;

/**
 * Choices of the catalog and content forms, labelled with the record's
 * Turkish name (the JSON columns cannot be searched in the database: they
 * keep Turkish letters escaped), so the selects load them once and search
 * them in the browser. Every list is small: categories, scents, notes,
 * products, authors.
 */
final class Options
{
    /**
     * Categories, a subcategory under its parent: "Mum › Kokulu Mum".
     *
     * @return array<int, string>
     */
    public static function categories(bool $rootsOnly = false, ?int $except = null): array
    {
        $categories = Category::query()->orderBy('sort')->orderBy('id')->get(['id', 'parent_id', 'name', 'sort']);
        $names = $categories->mapWithKeys(fn (Category $category): array => [$category->getKey() => (string) $category->translate('name', 'tr')]);
        $options = [];

        foreach ($categories->whereNull('parent_id') as $root) {
            if ($root->getKey() !== $except) {
                $options[$root->getKey()] = $names[$root->getKey()];
            }

            if ($rootsOnly) {
                continue;
            }

            foreach ($categories->where('parent_id', $root->getKey()) as $child) {
                if ($child->getKey() !== $except) {
                    $options[$child->getKey()] = $names[$root->getKey()].' › '.$names[$child->getKey()];
                }
            }
        }

        return $options;
    }

    /** @return array<int, string> */
    public static function scents(): array
    {
        return self::named(Scent::query()->orderBy('id')->get(['id', 'name']));
    }

    /** @return array<int, string> */
    public static function scentFamilies(): array
    {
        return self::named(ScentFamily::query()->orderBy('sort')->orderBy('id')->get(['id', 'name']));
    }

    /** @return array<int, string> */
    public static function scentNotes(): array
    {
        return collect(self::named(ScentNote::query()->orderBy('id')->get(['id', 'name'])))
            ->sortBy(fn (string $name): string => SearchText::fold($name))
            ->all();
    }

    /**
     * Scent notes by Turkish slug, for settings that list notes.
     *
     * @return array<string, string>
     */
    public static function scentNoteSlugs(): array
    {
        return ScentNote::query()
            ->orderBy('id')
            ->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn (ScentNote $note): array => [(string) $note->translate('slug', 'tr') => (string) $note->translate('name', 'tr')])
            ->sortBy(fn (string $name): string => SearchText::fold($name))
            ->all();
    }

    /**
     * Products by id ("Amber ve Sedir · Kokulu Mum").
     *
     * @return array<int, string>
     */
    public static function products(): array
    {
        return Product::query()
            ->orderBy('id')
            ->get(['id', 'name', 'type', 'kind_name'])
            ->mapWithKeys(fn (Product $product): array => [
                $product->getKey() => trim($product->translate('name', 'tr').' · '.($product->translate('kind_name', 'tr') ?: $product->type->label())),
            ])
            ->all();
    }

    /**
     * Products by their Turkish slug, for the lists that name products by
     * slug (a gift set's contents, a scent's pairings).
     *
     * @return array<string, string>
     */
    public static function productSlugs(): array
    {
        return Product::query()
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'type', 'kind_name'])
            ->mapWithKeys(fn (Product $product): array => [
                (string) $product->translate('slug', 'tr') => trim($product->translate('name', 'tr').' · '.($product->translate('kind_name', 'tr') ?: $product->type->label())),
            ])
            ->all();
    }

    /** @return array<int, string> */
    public static function blogCategories(): array
    {
        return self::named(BlogCategory::query()->orderBy('sort')->orderBy('id')->get(['id', 'name']));
    }

    /** @return array<int, string> */
    public static function authors(): array
    {
        return self::named(Author::query()->orderBy('sort')->orderBy('id')->get(['id', 'name']));
    }

    /**
     * Active coupons a campaign can name, by code.
     *
     * @return array<string, string>
     */
    public static function couponCodes(): array
    {
        return Coupon::query()
            ->whereNull('user_id')
            ->orderBy('code')
            ->pluck('code', 'code')
            ->all();
    }

    /**
     * The icons of the storefront's sprite (public/assets/icons.svg), by name.
     *
     * @return array<string, string>
     */
    public static function icons(): array
    {
        static $icons = null;

        if ($icons === null) {
            preg_match_all('/<symbol\s+id="([a-z0-9-]+)"/', (string) @file_get_contents(public_path('assets/icons.svg')), $matches);
            $icons = array_combine($matches[1], $matches[1]);
            ksort($icons);
        }

        return $icons;
    }

    /**
     * @param  iterable<Model>  $records
     * @return array<int, string>
     */
    private static function named(iterable $records): array
    {
        $options = [];

        foreach ($records as $record) {
            $options[$record->getKey()] = (string) $record->translate('name', 'tr');
        }

        return $options;
    }
}
