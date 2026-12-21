<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\OrderEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A step in an order's history (the "Hareketler" timeline): status is an
 * order status or a movement code (received, prepared, shipped,
 * transfer_centre, out_for_delivery, delivered, cancelled, payment_received
 * …); note is the translatable detail line; an estimate is a step not yet
 * reached (current).
 */
#[Fillable(['order_id', 'status', 'note', 'location', 'is_estimate', 'notify_customer', 'user_id', 'happened_at'])]
class OrderEvent extends Model
{
    /** @use HasFactory<OrderEventFactory> */
    use HasFactory, HasTranslations;

    /** Movement codes and their timeline titles. */
    public const TITLES = [
        'received' => 'Sipariş Alındı',
        'payment_received' => 'Ödeme Alındı',
        'prepared' => 'Hazırlandı',
        'shipped' => 'Kargoya Verildi',
        'ready_for_pickup' => 'Mağazada Hazır',
        'transfer_centre' => 'Transfer Merkezinde',
        'out_for_delivery' => 'Dağıtıma Çıkacak',
        'delayed' => 'Teslimat Gecikti',
        'delivery_failed' => 'Teslim Edilemedi',
        'delivered' => 'Teslim Edildi',
        'cancelled' => 'İptal Edildi',
        'refunded' => 'Para İadesi Yapıldı',
        'returned' => 'İade Edildi',
    ];

    /** @var array<int, string> */
    protected array $translatable = ['note'];

    protected function casts(): array
    {
        return [
            'is_estimate' => 'boolean',
            'notify_customer' => 'boolean',
            'happened_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function title(): Attribute
    {
        return Attribute::get(fn (): string => match (true) {
            /* “Dağıtıma Çıkacak” is the estimate; once it happened it is “Dağıtıma Çıktı”. */
            $this->status === 'out_for_delivery' && ! $this->is_estimate => __('Dağıtıma Çıktı'),
            isset(self::TITLES[$this->status]) => __(self::TITLES[$this->status]),
            default => $this->status,
        });
    }
}
