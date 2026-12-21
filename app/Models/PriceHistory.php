<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One price a size had from recorded_at on, in one sales channel
 * (price_histories). The struck-through price of a discount is the lowest
 * of these over the 10 days before the discount began; nobody types it
 * (App\Domain\Catalog\StrikethroughPrice).
 *
 * @property int $product_variant_id
 * @property string $channel
 * @property int $price
 * @property Carbon $recorded_at
 */
#[Fillable(['product_variant_id', 'channel', 'price', 'recorded_at'])]
class PriceHistory extends Model
{
    use HasFactory;

    public const CHANNEL_WEB = 'web';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
