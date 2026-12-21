<?php

namespace App\Models;

use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment attempt or capture for an order (iyzico, PayTR, transfer, cash on delivery). */
#[Fillable([
    'order_id', 'payment_method_id', 'provider', 'method', 'status', 'amount', 'refunded_amount', 'reference',
    'installments', 'card_brand', 'card_last4', 'raw', 'paid_at',
])]
#[Hidden(['raw'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'method' => PaymentMethodType::class,
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'refunded_amount' => 'integer',
            'installments' => 'integer',
            'raw' => 'encrypted:array',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function savedCard(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** "Visa •••• 4242". */
    protected function cardLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->card_last4 !== null
            ? trim($this->card_brand.' •••• '.$this->card_last4)
            : null);
    }
}
