<?php

namespace App\Models;

use App\Enums\LoyaltyTier;
use Database\Factories\LoyaltyAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The points account (docs/30-operations/50-loyalty.md § 8): a cache of
 * the ledger (point_entries) kept in the same transaction as every entry.
 * spend_12m is kuruş (finalised product total of the last 12 months).
 */
#[Fillable(['user_id', 'tier', 'tier_valid_until', 'spend_12m', 'balance_available', 'balance_pending'])]
class LoyaltyAccount extends Model
{
    /** @use HasFactory<LoyaltyAccountFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'tier' => 'member',
        'spend_12m' => 0,
        'balance_available' => 0,
        'balance_pending' => 0,
    ];

    protected function casts(): array
    {
        return [
            'tier' => LoyaltyTier::class,
            'tier_valid_until' => 'date',
            'spend_12m' => 'integer',
            'balance_available' => 'integer',
            'balance_pending' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the available points are worth, kuruş (1 point = config loyalty.point_value). */
    public function balanceValue(): int
    {
        return $this->balance_available * (int) config('loyalty.point_value');
    }

    /** Spend still needed for the next tier, kuruş; null at the top. */
    public function toNextTier(): ?int
    {
        $next = $this->tier->next();

        return $next !== null ? max(0, $next->threshold() - $this->spend_12m) : null;
    }
}
