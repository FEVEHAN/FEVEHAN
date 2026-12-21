<?php

namespace App\Models;

use Database\Factories\PaymentMethodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A saved card: only the provider's token and what the screen shows
 * (brand, last four digits, expiry, issuer "Garanti BBVA · Bonus"). The
 * card number never reaches the application. Route key {card} is the id.
 */
#[Fillable(['user_id', 'provider', 'token', 'brand', 'last4', 'exp_month', 'exp_year', 'holder', 'issuer', 'is_default'])]
#[Hidden(['token'])]
class PaymentMethod extends Model
{
    /** @use HasFactory<PaymentMethodFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'exp_month' => 'integer',
            'exp_year' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** "Visa •••• 4242". */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => $this->brand.' •••• '.$this->last4);
    }

    /** "08/28". */
    protected function expiry(): Attribute
    {
        return Attribute::get(fn (): string => sprintf('%02d/%02d', $this->exp_month, $this->exp_year % 100));
    }

    protected function isExpired(): Attribute
    {
        return Attribute::get(fn (): bool => now()->greaterThan(now()->setDate($this->exp_year, $this->exp_month, 1)->endOfMonth()));
    }

    /** Expires within the next two months (the "Son Kullanma" warning). */
    protected function expiresSoon(): Attribute
    {
        return Attribute::get(fn (): bool => ! $this->is_expired
            && now()->addMonths(2)->greaterThan(now()->setDate($this->exp_year, $this->exp_month, 1)->endOfMonth()));
    }
}
