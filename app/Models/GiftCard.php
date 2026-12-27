<?php

namespace App\Models;

use App\Support\Localization\Locales;
use Database\Factories\GiftCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A digital gift card (HK7Q-2M9X-4PLD): bought as an order line, e-mailed
 * to the recipient on deliver_at, spent across orders until the balance
 * or expires_at (config shop.gift_card.years) runs out. token is the
 * recipient's link (/hediye-kartiniz/<token>/). user_id is the account
 * that holds it (the recipient once added). closed_at: the order it was
 * bought with was cancelled or its price given back; closed for good,
 * with nothing left on it.
 */
#[Fillable([
    'code', 'initial_amount', 'balance', 'expires_at', 'user_id', 'recipient_name', 'recipient_email', 'recipient_phone',
    'sender_name', 'message', 'deliver_at', 'delivered_at', 'token', 'order_item_id', 'is_active', 'closed_at',
])]
#[Hidden(['token'])]
class GiftCard extends Model
{
    /** @use HasFactory<GiftCardFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        static::creating(function (GiftCard $card): void {
            $card->code = blank($card->code) ? static::newCode() : mb_strtoupper($card->code);
            $card->token = blank($card->token) ? Str::random(40) : $card->token;
        });
    }

    protected function casts(): array
    {
        return [
            'initial_amount' => 'integer',
            'balance' => 'integer',
            'expires_at' => 'date',
            'deliver_at' => 'datetime',
            'delivered_at' => 'datetime',
            'is_active' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** @return HasMany<GiftCardTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class)->orderBy('created_at')->orderBy('id');
    }

    /** The panel team's internal notes, newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }

    /** "•••• 4PLD": the code as shown when not the owner's own screen. */
    protected function maskedCode(): Attribute
    {
        return Attribute::get(fn (): string => '•••• '.Str::afterLast($this->code, '-'));
    }

    protected function isExpired(): Attribute
    {
        return Attribute::get(fn (): bool => $this->expires_at->endOfDay()->isPast());
    }

    /** Somebody has paid with it: its price is not given back any more (gift card terms § 8). */
    public function isSpentFrom(): bool
    {
        return $this->balance < $this->initial_amount;
    }

    public function isUsable(): bool
    {
        return $this->is_active && ! $this->is_expired && $this->balance > 0;
    }

    /** @param  Builder<GiftCard>  $query */
    public function scopeUsable(Builder $query): void
    {
        $query->where('is_active', true)->where('balance', '>', 0)->whereDate('expires_at', '>=', now());
    }

    /**
     * Bought but not sent yet: the buyer may still correct the recipient.
     *
     * @param  Builder<GiftCard>  $query
     */
    public function scopeAwaitingDelivery(Builder $query): void
    {
        $query->whereNull('delivered_at')->whereNull('closed_at');
    }

    /**
     * Bought in an order whose payment has not come: closed until then
     * (ConfirmOrder::issueGiftCards opens it).
     *
     * @param  Builder<GiftCard>  $query
     */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->awaitingDelivery()->where('is_active', false)
            ->whereHas('orderItem.order', fn (Builder $order) => $order->whereNull('paid_at'));
    }

    public function isAwaitingPayment(): bool
    {
        return ! $this->is_active && $this->isAwaitingDelivery()
            && $this->order_item_id !== null && $this->orderItem?->order?->paid_at === null;
    }

    public function isAwaitingDelivery(): bool
    {
        return $this->delivered_at === null && $this->closed_at === null;
    }

    /** Bought “for myself”: the card went to the address the order was placed with. */
    public function isForBuyer(): bool
    {
        $buyer = $this->orderItem?->order?->email;

        return filled($buyer) && Str::lower((string) $buyer) === Str::lower((string) $this->recipient_email);
    }

    /** @param  Builder<GiftCard>  $query */
    public function scopeForCode(Builder $query, string $code): void
    {
        $query->where('code', static::normalizeCode($code) ?? mb_strtoupper(trim($code)));
    }

    /**
     * The code as stored, whatever was typed: “hk7q 2m9x4pld” and
     * “HK7Q-2M9X-4PLD” are the same card (balance page: “tireler isteğe
     * bağlı”). Null unless it is 12 letters and digits.
     */
    public static function normalizeCode(string $code): ?string
    {
        $plain = mb_strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return strlen($plain) === 12 ? implode('-', str_split($plain, 4)) : null;
    }

    /**
     * The recipient's page (/hediye-kartiniz/?t=…), the link of the gift
     * card e-mail: signed, never expiring (the card lasts its years), in
     * the given language.
     */
    public function viewUrl(?string $locale = null): string
    {
        return Locales::in($locale ?? app()->getLocale(), fn (): string => URL::signedRoute('gift-card-view', ['t' => $this->token]));
    }

    /** XXXX-XXXX-XXXX without look-alike characters (0/O, 1/I/L). */
    public static function newCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        do {
            $code = implode('-', array_map(
                fn (): string => implode('', array_map(fn (): string => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 4))),
                range(1, 3),
            ));
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }
}
