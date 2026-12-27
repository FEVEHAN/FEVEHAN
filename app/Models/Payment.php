<?php

namespace App\Models;

use App\Domain\Payments\PaymentManager;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A payment attempt or capture for an order (iyzico, PayTR, transfer, cash
 * on delivery). added_variant_id: the product it adds to an order already
 * paid (OrderAddOns); empty for the order's own payment.
 */
#[Fillable([
    'order_id', 'payment_method_id', 'added_variant_id', 'provider', 'method', 'status', 'amount', 'refunded_amount', 'reference',
    'installments', 'card_brand', 'card_last4', 'raw', 'paid_at',
])]
#[Hidden(['raw'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /** Card brands by the spellings providers use. */
    public const BRANDS = [
        'visa' => 'Visa', 'mastercard' => 'Mastercard', 'master' => 'Mastercard', 'master_card' => 'Mastercard', 'troy' => 'Troy',
        'amex' => 'American Express', 'american_express' => 'American Express',
    ];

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

    /** @return BelongsTo<ProductVariant, $this> */
    public function addedVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'added_variant_id');
    }

    /** It pays for a product added to an order that was already paid. */
    public function isAddOn(): bool
    {
        return $this->added_variant_id !== null;
    }

    /** The bank approved it when the order no longer needed the money: all of it went straight back (CardPayment). */
    public function wasSentBack(): bool
    {
        return (bool) (((array) $this->raw)['sent_back'] ?? false);
    }

    /** @return HasMany<PaymentRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->orderBy('id');
    }

    /** "Visa •••• 4242". */
    protected function cardLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->card_last4)
            ? trim(self::brandName($this->card_brand).' •••• '.$this->card_last4)
            : null);
    }

    /** A provider holds the money and sends it back when asked; otherwise the team recorded the payment by hand. */
    public function isAutomatic(): bool
    {
        return isset(PaymentManager::DRIVERS[(string) $this->provider]);
    }

    /** The brand as it writes itself, however a provider or a saved card spells it. */
    public static function brandName(?string $brand): string
    {
        return self::BRANDS[strtolower(str_replace(' ', '_', (string) $brand))] ?? (string) $brand;
    }
}
