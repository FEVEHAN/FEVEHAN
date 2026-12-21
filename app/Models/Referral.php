<?php

namespace App\Models;

use App\Enums\ReferralStatus;
use Database\Factories\ReferralFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One invite through a member's link (/davet/elif250/): opened, ordered
 * (points pending until the friend's order is final), rewarded.
 * referred_name is what the referrer sees ("Deniz Y.").
 */
#[Fillable([
    'referrer_id', 'referred_user_id', 'referred_name', 'referred_email', 'order_id', 'status', 'points', 'opened_at',
    'ordered_at', 'delivered_at', 'rewarded_at',
])]
class Referral extends Model
{
    /** @use HasFactory<ReferralFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'opened',
        'points' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => ReferralStatus::class,
            'points' => 'integer',
            'opened_at' => 'datetime',
            'ordered_at' => 'datetime',
            'delivered_at' => 'datetime',
            'rewarded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Rewarded this calendar year (the yearly cap). @param  Builder<Referral>  $query */
    public function scopeRewardedThisYear(Builder $query): void
    {
        $query->where('status', ReferralStatus::Rewarded)->whereYear('rewarded_at', now()->year);
    }
}
