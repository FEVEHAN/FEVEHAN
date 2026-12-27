<?php

namespace App\Domain\Catalog;

use App\Domain\Content\Pages\CareHubPage;
use App\Domain\Content\Pages\EngravingPage;
use App\Domain\Content\Pages\RefillProgramPage;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Scent;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the panel picks by Turkish slug (the mega menu's showcase, the box
 * builder's groups, a gift set's contents, a scent's pairs, the products
 * and articles of the service pages) follows the record when its slug
 * changes. Without this a renamed product silently left every place it
 * was picked for (decision 0189).
 */
final class SlugReferences
{
    /** The settings that pick products by slug. */
    private const PRODUCT_SETTINGS = ['mega', 'box_builder', 'early_access', EngravingPage::SETTING, RefillProgramPage::SETTING];

    /** The keys that hold product slugs, wherever they sit; a text that happens to equal a slug is left alone. */
    private const PRODUCT_KEYS = ['products', 'product', 'refill', 'diffuser', 'set_items', 'pairs'];

    /** Called when a record was saved, before its originals are synced. */
    public static function follow(Model $model): void
    {
        $old = self::turkish($model->getRawOriginal('slug'));
        $new = self::turkish($model->getAttributes()['slug'] ?? null);

        if ($old === '' || $new === '' || $old === $new) {
            return;
        }

        match (true) {
            $model instanceof Product => self::product($old, $new),
            $model instanceof Category => self::category($old, $new),
            $model instanceof BlogPost => self::setting(CareHubPage::SETTING, fn (array $value): array => self::replace($value, $old, $new, true)),
            default => null,
        };
    }

    private static function product(string $old, string $new): void
    {
        foreach (self::PRODUCT_SETTINGS as $key) {
            self::setting($key, fn (array $value): array => self::replace($value, $old, $new, $key === EngravingPage::SETTING));
        }

        self::column(Product::withTrashed(), 'details', $old, $new);
        self::column(Scent::withTrashed(), 'content', $old, $new);
        self::column(Page::withTrashed(), 'sections', $old, $new);
    }

    /** The showcase of a top category is kept under the category's slug. */
    private static function category(string $old, string $new): void
    {
        self::setting('mega', function (array $value) use ($old, $new): array {
            if (! is_array($value['products'][$old] ?? null)) {
                return $value;
            }

            $products = [];

            foreach ($value['products'] as $key => $picked) {
                if ($key !== $new) {
                    $products[$key === $old ? $new : $key] = $picked;
                }
            }

            return [...$value, 'products' => $products];
        });
    }

    /** @param  callable(array<array-key, mixed>): array<array-key, mixed>  $change */
    private static function setting(string $key, callable $change): void
    {
        $setting = Setting::query()->where('key', $key)->first();

        if (! is_array($setting?->value)) {
            return;
        }

        $value = $change($setting->value);

        if ($value !== $setting->value) {
            $setting->update(['value' => $value]);
        }
    }

    /** @param  Builder<covariant Model>  $query */
    private static function column(Builder $query, string $column, string $old, string $new): void
    {
        $query->where($column, 'like', '%"'.$old.'"%')->get()->each(function (Model $record) use ($column, $old, $new): void {
            $value = json_decode((string) $record->getRawOriginal($column), true);

            if (! is_array($value)) {
                return;
            }

            $changed = self::replace($value, $old, $new);

            if ($changed !== $value) {
                $record->setAttribute($column, $changed);
                $record->save();
            }
        });
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @param  bool  $inside  whether the values here are slugs (under one of PRODUCT_KEYS)
     * @return array<array-key, mixed>
     */
    private static function replace(array $value, string $old, string $new, bool $inside = false): array
    {
        foreach ($value as $key => $item) {
            $slugs = $inside || in_array($key, self::PRODUCT_KEYS, true);

            $value[$key] = match (true) {
                is_array($item) => self::replace($item, $old, $new, $slugs),
                $slugs && $item === $old => $new,
                default => $item,
            };
        }

        return $value;
    }

    private static function turkish(mixed $slugs): string
    {
        $slugs = is_string($slugs) ? json_decode($slugs, true) : $slugs;

        return is_array($slugs) ? trim((string) ($slugs['tr'] ?? '')) : '';
    }
}
