<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Localization\Locales;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A size of a product with its own SKU, price and stock. name is the
 * size ("220 g", "250 ml Dolum"); size_code is the submitted value
 * (small/medium/large for candles, 100ml, 250ml_refill …). Stock null =
 * not counted (digital gift card).
 */
#[Fillable([
    'product_id', 'sku', 'name', 'size_code', 'price', 'compare_at_price', 'stock', 'low_stock_threshold',
    'weight_grams', 'shelf', 'burn_time', 'is_default', 'sort',
])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory, HasTranslations;

    /** Size names of the candle sizes (pages_shop.candle_sizes). */
    public const SIZE_NAMES = ['small' => 'Küçük', 'medium' => 'Orta', 'large' => 'Büyük'];

    /** @var array<int, string> */
    protected array $translatable = ['name', 'burn_time'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'is_default' => false,
        'sort' => 0,
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'stock' => 'integer',
            'low_stock_threshold' => 'integer',
            'weight_grams' => 'integer',
            'is_default' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<CartItem, $this> */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return HasMany<StockAlert, $this> */
    public function stockAlerts(): HasMany
    {
        return $this->hasMany(StockAlert::class);
    }

    protected function isSoldOut(): Attribute
    {
        return Attribute::get(fn (): bool => $this->stock !== null && $this->stock <= 0);
    }

    /** A few left: "Stokta son 3 ürün". */
    protected function isLowStock(): Attribute
    {
        return Attribute::get(fn (): bool => $this->stock !== null
            && $this->stock > 0
            && $this->stock <= ($this->low_stock_threshold ?? (int) config('shop.low_stock_threshold')));
    }

    /** "Orta" for a candle size, otherwise the size itself. */
    protected function sizeName(): Attribute
    {
        return Attribute::get(fn (): string => isset(self::SIZE_NAMES[$this->size_code])
            ? __(self::SIZE_NAMES[$this->size_code])
            : (string) $this->name);
    }

    /** The line-item text: "Orta · 220 g", "100 ml". */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => isset(self::SIZE_NAMES[$this->size_code])
            ? __(self::SIZE_NAMES[$this->size_code]).' · '.$this->name
            : (string) $this->name);
    }

    /** The label in every language, as an order line keeps it; null when the size has no name. @return array<string, string>|null */
    public function labels(): ?array
    {
        $labels = [];

        foreach (Locales::known() as $locale) {
            $labels[$locale] = Locales::in($locale, fn (): string => (string) $this->label);
        }

        return array_filter($labels, filled(...)) ?: null;
    }

    protected function discountPercent(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->compare_at_price !== null && $this->compare_at_price > $this->price
            ? (int) round(($this->compare_at_price - $this->price) / $this->compare_at_price * 100)
            : null);
    }

    /** Units that can still be added (null: not counted). */
    public function available(): ?int
    {
        return $this->stock === null ? null : max(0, $this->stock);
    }

    /** @param  Builder<ProductVariant>  $query */
    public function scopeInStock(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('stock')->orWhere('stock', '>', 0));
    }
}
