<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Localization\Locales;
use Database\Factories\OrderEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A step in an order's history (the "Hareketler" timeline): status is an
 * order status or a movement code (received, prepared, shipped,
 * transfer_centre, out_for_delivery, delivered, cancelled, payment_received
 * …); note is the translatable detail line; an estimate is a step not yet
 * reached (current). refund_amount: money given back without a return
 * that the order's totals still hold (kuruş, SalesReport). request: what a
 * cancellation request asks for, units (order_item_id => units, empty for
 * the whole order) and the reason code.
 */
#[Fillable(['order_id', 'status', 'note', 'request', 'refund_amount', 'location', 'is_estimate', 'notify_customer', 'user_id', 'happened_at'])]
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
        'cancellation_requested' => 'İptal Talebi Alındı',
        'lines_added' => 'Siparişe Ürün Eklendi',
        'lines_cancelled' => 'Siparişten Ürün Çıkarıldı',
        'cancelled' => 'İptal Edildi',
        'refunded' => 'Para İadesi Yapıldı',
        'returned' => 'İade Edildi',
    ];

    /** The steps whose note names the products that joined or left the order. */
    public const LINE_CHANGES = ['lines_added', 'lines_cancelled'];

    /** The steps that answer a customer's cancellation request: done, or the parcel left before it. */
    public const CANCELLATION_ANSWERS = ['lines_cancelled', 'cancelled', 'refunded', 'shipped', 'ready_for_pickup'];

    /** Generic words a stored place may carry; each is a translation key. */
    private const PLACE_WORDS = ['Atölye', 'Transfer Merkezi', 'Aktarma Merkezi', 'Dağıtım Merkezi', 'Mağaza'];

    /** @var array<int, string> */
    protected array $translatable = ['note'];

    protected function casts(): array
    {
        return [
            'request' => 'array',
            'refund_amount' => 'integer',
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

    /**
     * The cancellation requests no later step has answered.
     *
     * @param  Builder<OrderEvent>  $query
     */
    public function scopeUnansweredCancellation(Builder $query): void
    {
        $query
            ->where('status', 'cancellation_requested')
            ->whereNotExists(fn ($answer) => $answer
                ->from('order_events as answers')
                ->whereColumn('answers.order_id', 'order_events.order_id')
                ->whereColumn('answers.id', '>', 'order_events.id')
                ->whereIn('answers.status', self::CANCELLATION_ANSWERS));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A stored place (“Atölye, Kadıköy”, “Kadıköy şubesi”) as the reader's
     * language writes it: the generic words are translated, proper names
     * stay. The stored text is Turkish and is never changed.
     */
    public static function place(?string $location): string
    {
        $location = trim((string) $location);

        if ($location === '' || app()->getLocale() === Locales::DEFAULT) {
            return $location;
        }

        return implode(', ', array_map(fn (string $part): string => match (true) {
            preg_match('/^(.+)\s+[Şş]ubesi$/u', $part, $branch) === 1 => __(':name Şubesi', ['name' => $branch[1]]),
            in_array($part, self::PLACE_WORDS, true) => __($part),
            default => $part,
        }, explode(', ', $location)));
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
