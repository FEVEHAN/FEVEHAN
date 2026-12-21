<?php

namespace App\Models;

use App\Models\Concerns\HasRecordNumber;
use App\Support\Localization\Locales;
use Database\Factories\GiftReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A gift receipt (HF-2026-000012): what was sent, without prices, for the
 * recipient to exchange or return as gift card balance until expires_at.
 * items: [{order_item_id, quantity}]. token is the recipient's link.
 */
#[Fillable([
    'number', 'order_id', 'token', 'recipient_name', 'sender_name', 'message', 'items', 'expires_at', 'used_at',
])]
#[Hidden(['token'])]
class GiftReceipt extends Model
{
    /** @use HasFactory<GiftReceiptFactory> */
    use HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'HF';

    protected static function booted(): void
    {
        static::creating(function (GiftReceipt $receipt): void {
            $receipt->token = blank($receipt->token) ? Str::random(40) : $receipt->token;
        });
    }

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'expires_at' => 'date',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isValid(): bool
    {
        return $this->used_at === null && ! $this->expires_at->endOfDay()->isPast();
    }

    /**
     * The recipient's page (/hediye-fisi/?t=…), the link printed on the
     * receipt and sent with the gift: signed, in the given language (by
     * default the order's).
     */
    public function viewUrl(?string $locale = null): string
    {
        $locale ??= $this->order?->locale ?: Locales::DEFAULT;

        return Locales::in($locale, fn (): string => URL::signedRoute('gift-receipt', ['t' => $this->token]));
    }
}
