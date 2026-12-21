<?php

namespace App\Filament\Resources\Customers\Support;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Models\PointEntry;
use App\Models\PointRedemption;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A points correction by hand (50-loyalty.md § 8: "adjust" with a reason,
 * only by an authorised role). The ledger stays append-only: a credit is a
 * new available entry that lapses after loyalty.expiry_months; a debit is a
 * spent "adjust" entry that takes the points from the earliest-expiring
 * earnings (FIFO, point_redemptions keep the trail) and never goes below
 * zero. The balances are rebuilt from the ledger in the same transaction.
 */
final class PointAdjustment
{
    public function __construct(private LoyaltyService $loyalty) {}

    public function apply(User $customer, int $points, string $reason, User $by): PointEntry
    {
        if ($points === 0) {
            throw new DomainException(__('Puan sıfır olamaz.'));
        }

        return DB::transaction(function () use ($customer, $points, $reason, $by): PointEntry {
            $meta = ['reason' => $reason, 'by' => $by->getKey(), 'by_name' => $by->full_name];
            $key = 'adjust:manual:'.Str::uuid()->toString();

            if ($points > 0) {
                $entry = PointEntry::query()->create([
                    'user_id' => $customer->getKey(),
                    'type' => PointEntryType::Adjust,
                    'status' => PointEntryStatus::Available,
                    'points' => $points,
                    'remaining' => $points,
                    'expires_at' => now()->addMonths((int) config('loyalty.expiry_months', 12)),
                    'available_at' => now(),
                    'idempotency_key' => $key,
                    'meta' => $meta,
                ]);
            } else {
                $entry = $this->debit($customer, abs($points), $key, $meta);
            }

            $this->loyalty->sync($customer);

            return $entry;
        });
    }

    /** @param  array<string, mixed>  $meta */
    private function debit(User $customer, int $points, string $key, array $meta): PointEntry
    {
        $earnings = PointEntry::query()
            ->where('user_id', $customer->getKey())
            ->available()
            ->fifo()
            ->lockForUpdate()
            ->get();

        $balance = (int) $earnings->sum('remaining');

        if ($points > $balance) {
            throw new DomainException(__('Kullanılabilir bakiye :balance puan; daha fazlası düşülemez.', ['balance' => number_text($balance)]));
        }

        $entry = PointEntry::query()->create([
            'user_id' => $customer->getKey(),
            'type' => PointEntryType::Adjust,
            'status' => PointEntryStatus::Spent,
            'points' => -$points,
            'remaining' => 0,
            'idempotency_key' => $key,
            'meta' => $meta,
        ]);

        $left = $points;

        foreach ($earnings as $earning) {
            if ($left <= 0) {
                break;
            }

            $take = min($left, (int) $earning->remaining);
            $earning->forceFill(['remaining' => $earning->remaining - $take])->save();

            PointRedemption::query()->create([
                'spend_entry_id' => $entry->getKey(),
                'earn_entry_id' => $earning->getKey(),
                'points' => $take,
            ]);

            $left -= $take;
        }

        return $entry;
    }
}
