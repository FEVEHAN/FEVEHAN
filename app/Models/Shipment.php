<?php

namespace App\Models;

use App\Domain\Orders\StorePickup;
use App\Enums\ShipmentStatus;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A parcel with the carrier: tracking number, state, the carrier's
 * movements (events: [{status, at, location, note}]) and the label file.
 */
#[Fillable([
    'order_id', 'carrier', 'tracking_number', 'status', 'events', 'label', 'delivered_to', 'proof_photo',
    'shipped_at', 'delivered_at',
])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'events' => 'array',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    protected function carrierName(): Attribute
    {
        return Attribute::get(fn (): string => $this->carrier === StorePickup::METHOD ? __('Mağazadan Teslim') : (string) config('shop.carriers.'.$this->carrier, $this->carrier));
    }

    /**
     * The lines in this parcel of a partial shipment (shipments.items);
     * empty when the parcel holds the whole order.
     *
     * @return Attribute<array<int, array{order_item_id: int, quantity: int}>, never>
     */
    protected function parcelItems(): Attribute
    {
        return Attribute::get(function (): array {
            $items = $this->getAttributeFromArray('items');

            return is_string($items) ? (json_decode($items, true) ?: []) : [];
        });
    }
}
