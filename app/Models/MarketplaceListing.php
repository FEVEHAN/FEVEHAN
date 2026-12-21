<?php

namespace App\Models;

use Database\Factories\MarketplaceListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One product size listed on a marketplace (decision 0151): the shop's
 * stock and price are the truth and are pushed out (MarketplaceSync); the
 * listing remembers what the marketplace was last told, so only changes
 * go out, and how the last push ended.
 *
 * @property int $id
 * @property string $channel
 * @property int $product_variant_id
 * @property string $external_sku
 * @property ?int $price_override
 * @property int $stock_buffer
 * @property bool $is_active
 * @property ?int $synced_stock
 * @property ?int $synced_price
 * @property ?Carbon $last_synced_at
 * @property ?string $last_status
 * @property ?string $last_error
 */
class MarketplaceListing extends Model
{
    /** @use HasFactory<MarketplaceListingFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @param  Builder<MarketplaceListing>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function channelName(): string
    {
        return (string) config('marketplace.channels.'.$this->channel, $this->channel);
    }
}
