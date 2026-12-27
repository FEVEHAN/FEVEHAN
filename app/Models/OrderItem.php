<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An order line as it was sold: name and size in both languages, SKU,
 * unit price and total in kuruş; discount_total is the line's own share of
 * the order's coupon (null: an order older than the column); options holds
 * gift wrap, label text, subscription interval, the gift card's
 * recipient, or that the line joined the paid order later with a payment
 * of its own (add_on, OrderAddOns). A line taken out of the order before it left
 * (OrderStatusTransitions::cancelLines) keeps its row with no units.
 */
#[Fillable([
    'order_id', 'product_id', 'product_variant_id', 'name', 'variant_name', 'sku', 'unit_price', 'compare_at_price',
    'quantity', 'line_total', 'discount_total', 'options', 'returned_quantity',
])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'variant_name'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'returned_quantity' => 0,
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'compare_at_price' => 'integer',
            'quantity' => 'integer',
            'line_total' => 'integer',
            'discount_total' => 'integer',
            'options' => 'array',
            'returned_quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return HasMany<ReturnItem, $this> */
    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    /** Added on the confirmation page and paid on its own: no coupon, points or instalment interest falls on it. */
    public function isAddOn(): bool
    {
        return (bool) ($this->options['add_on'] ?? false);
    }

    /** Units still returnable. */
    protected function returnableQuantity(): Attribute
    {
        return Attribute::get(fn (): int => max(0, $this->quantity - $this->returned_quantity));
    }

    protected function isGift(): Attribute
    {
        return Attribute::get(fn (): bool => (bool) ($this->options['gift_wrap'] ?? false));
    }
}
