<?php

namespace App\Models;

use Database\Factories\CartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A shopping cart: a member's (user_id) or a guest's (session_id), with
 * what checkout carries over (coupon, points to spend, gift wrap and note,
 * gift receipt, gift card code). reminded_at: the abandoned-cart e-mail.
 */
#[Fillable([
    'user_id', 'session_id', 'email', 'coupon_code', 'points', 'gift_wrap', 'gift_message', 'gift_receipt',
    'gift_card_code', 'locale', 'reminded_at',
])]
class Cart extends Model
{
    /** @use HasFactory<CartFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'points' => 0,
        'gift_wrap' => false,
        'gift_receipt' => false,
        'locale' => 'tr',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'checkout_started_at' => 'datetime',
            'gift_wrap' => 'boolean',
            'gift_receipt' => 'boolean',
            'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CartItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /** Units in the cart (the header count). */
    protected function itemsCount(): Attribute
    {
        return Attribute::get(fn (): int => (int) $this->items->sum('quantity'));
    }

    /** Sum of the lines at today's prices, kuruş. */
    protected function subtotal(): Attribute
    {
        return Attribute::get(fn (): int => (int) $this->items->sum(fn (CartItem $item): int => $item->line_total));
    }

    public function isEmpty(): bool
    {
        return $this->items->isEmpty();
    }
}
