<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ProductTypeOptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A product type the panel's product form lists, adds, renames and removes
 * (decision 0157). Its behaviour is one of the ProductType cases; the row
 * with a key is that behaviour's own name, shown wherever the case is.
 */
#[Fillable(['key', 'behavior', 'name', 'sort'])]
class ProductTypeOption extends Model
{
    /** @use HasFactory<ProductTypeOptionFactory> */
    use HasFactory, HasTranslations;

    private const CACHE = 'product-types';

    protected $table = 'product_types';

    /** @var array<int, string> */
    protected array $translatable = ['name'];

    protected static function booted(): void
    {
        static::saved(function (ProductTypeOption $option): void {
            Cache::memo()->forget(self::CACHE);

            // Its products take the new behaviour and are found by the new name.
            Product::withTrashed()->where('product_type_id', $option->getKey())->get()
                ->each(function (Product $product) use ($option): void {
                    $product->setAttribute('type', $option->behavior);
                    $product->search_text = $product->buildSearchText();
                    $product->save();
                });
        });

        static::deleted(fn (): bool => Cache::memo()->forget(self::CACHE));
    }

    protected function casts(): array
    {
        return ['behavior' => ProductType::class, 'sort' => 'integer'];
    }

    /**
     * Every type by id, read once: product cards name their type without a query each.
     *
     * @return array<int, array{key: ?string, behavior: string, name: array<string, string>}>
     */
    public static function map(): array
    {
        return rescue(fn (): array => Cache::memo()->rememberForever(self::CACHE, fn (): array => self::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (ProductTypeOption $option): array => [$option->getKey() => [
                'key' => $option->key,
                'behavior' => $option->behavior->value,
                'name' => $option->getTranslations('name'),
            ]])
            ->all()), [], false);
    }

    public static function nameOf(int|string|null $id, ?string $locale = null): ?string
    {
        $name = self::map()[(int) $id]['name'] ?? [];

        return ($name[$locale ?? app()->getLocale()] ?? $name['tr'] ?? null) ?: null;
    }

    /** The name a behaviour was given in this language, or null when its row is gone. */
    public static function builtinName(string $key, string $locale): ?string
    {
        foreach (self::map() as $option) {
            if ($option['key'] === $key) {
                return ($option['name'][$locale] ?? null) ?: null;
            }
        }

        return null;
    }

    public static function builtinId(string $key): ?int
    {
        foreach (self::map() as $id => $option) {
            if ($option['key'] === $key) {
                return $id;
            }
        }

        return null;
    }

    public static function behaviorOf(int|string|null $id): ?string
    {
        return self::map()[(int) $id]['behavior'] ?? null;
    }

    /** @return array<int, string> */
    public static function options(): array
    {
        return collect(self::map())->map(fn (array $option, int $id): string => (string) self::nameOf($id, 'tr'))->all();
    }
}
