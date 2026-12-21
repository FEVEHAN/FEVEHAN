<?php

namespace App\Domain\Reports;

use App\Enums\LoyaltyTier;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Models\LoyaltyAccount;
use App\Models\PointEntry;

/**
 * What the points programme owes (the "Puan Yükümlülüğü" report,
 * 50-loyalty.md): the points customers can spend and their lira value
 * (loyalty.point_value kuruş a point), the points still pending, when the
 * available ones lapse, the balance by tier, and the period's flow.
 */
final class PointsLiabilityReport
{
    /** Expiry windows, in days from today. */
    public const WINDOWS = [30, 60, 90];

    /**
     * @return array{available: int, available_value: int, pending: int, pending_value: int, accounts: int, holders: int}
     */
    public function totals(): array
    {
        $available = (int) PointEntry::query()->available()->sum('remaining');
        $pending = (int) PointEntry::query()->where('status', PointEntryStatus::Pending->value)->sum('points');
        $value = (int) config('loyalty.point_value');

        return [
            'available' => $available,
            'available_value' => $available * $value,
            'pending' => $pending,
            'pending_value' => $pending * $value,
            'accounts' => LoyaltyAccount::query()->count(),
            'holders' => LoyaltyAccount::query()->where('balance_available', '>', 0)->count(),
        ];
    }

    /**
     * Available points by when they lapse: within 30, 31–60, 61–90 days, later, never.
     *
     * @return array<string, array{label: string, points: int, value: int}>
     */
    public function expiries(): array
    {
        $rows = [];
        $start = 0;
        $value = (int) config('loyalty.point_value');

        foreach (self::WINDOWS as $days) {
            $points = (int) PointEntry::query()->available()
                ->whereNotNull('expires_at')
                ->where('expires_at', '>', now()->addDays($start))
                ->where('expires_at', '<=', now()->addDays($days))
                ->sum('remaining');

            $rows[(string) $days] = [
                'label' => $start === 0 ? __(':days gün içinde', ['days' => $days]) : __(':from–:to gün', ['from' => $start + 1, 'to' => $days]),
                'points' => $points,
                'value' => $points * $value,
            ];
            $start = $days;
        }

        $later = (int) PointEntry::query()->available()->whereNotNull('expires_at')->where('expires_at', '>', now()->addDays($start))->sum('remaining');
        $never = (int) PointEntry::query()->available()->whereNull('expires_at')->sum('remaining');

        $rows['later'] = ['label' => __(':days günden sonra', ['days' => $start]), 'points' => $later, 'value' => $later * $value];
        $rows['never'] = ['label' => __('Süresiz'), 'points' => $never, 'value' => $never * $value];

        return $rows;
    }

    /**
     * Accounts and points by tier.
     *
     * @return array<string, array{label: string, accounts: int, points: int, value: int}>
     */
    public function tiers(): array
    {
        $value = (int) config('loyalty.point_value');
        $rows = LoyaltyAccount::query()
            ->toBase()
            ->selectRaw('tier, count(*) as accounts, coalesce(sum(balance_available), 0) as points')
            ->groupBy('tier')
            ->get()
            ->keyBy('tier');

        $tiers = [];

        foreach (LoyaltyTier::cases() as $tier) {
            $points = (int) ($rows[$tier->value]->points ?? 0);
            $tiers[$tier->value] = [
                'label' => $tier->label(),
                'accounts' => (int) ($rows[$tier->value]->accounts ?? 0),
                'points' => $points,
                'value' => $points * $value,
            ];
        }

        return $tiers;
    }

    /**
     * The period's movements: points written (earned, rewards, refunds) and
     * taken (spent, expired, adjusted down), by entry type.
     *
     * @return array<string, array{label: string, credit: int, debit: int}>
     */
    public function flow(Period $period): array
    {
        $rows = PointEntry::query()
            ->whereBetween('created_at', [$period->from, $period->until])
            ->whereNot('status', PointEntryStatus::Cancelled->value)
            ->toBase()
            ->selectRaw('type, coalesce(sum(case when points > 0 then points else 0 end), 0) as credit, coalesce(sum(case when points < 0 then -points else 0 end), 0) as debit')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $flow = [];

        foreach (PointEntryType::cases() as $type) {
            $credit = (int) ($rows[$type->value]->credit ?? 0);
            $debit = (int) ($rows[$type->value]->debit ?? 0);

            if ($credit === 0 && $debit === 0) {
                continue;
            }

            $flow[$type->value] = ['label' => $type->label(), 'credit' => $credit, 'debit' => $debit];
        }

        return $flow;
    }
}
