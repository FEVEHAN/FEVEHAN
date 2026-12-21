<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\GiftCardTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A movement on a gift card: + loaded, − spent on an order, + refunded (kuruş). */
#[Fillable(['gift_card_id', 'order_id', 'amount', 'balance_after', 'note', 'created_at'])]
class GiftCardTransaction extends Model
{
    /** @use HasFactory<GiftCardTransactionFactory> */
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['note'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    /** @return BelongsTo<GiftCard, $this> */
    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
