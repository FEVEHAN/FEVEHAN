<?php

namespace App\Domain\Loyalty;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\ProductType;
use App\Enums\ReferralStatus;
use App\Enums\ReviewStatus;
use App\Events\CouponAssigned;
use App\Events\PointsEarned;
use App\Events\ReferralRewarded;
use App\Events\TierUpgraded;
use App\Models\Coupon;
use App\Models\LoyaltyAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PointEntry;
use App\Models\PointRedemption;
use App\Models\Referral;
use App\Models\Review;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The points programme (docs/30-operations/50-loyalty.md, config/loyalty.php).
 *
 * The ledger (point_entries) is only appended to; after insert only
 * status and remaining change. Balances on loyalty_accounts are a cache
 * rebuilt from the ledger in the same transaction. Every entry carries an
 * idempotency key, so a job that runs twice writes nothing twice.
 *
 * - spend: the points an order uses, reserved with the order (FIFO, the
 *   earliest expiry first, point_redemptions keep the trail);
 * - earnPending: the order's points once it is paid, pending;
 * - finalize: delivered + return window without an open return: the
 *   points become available for 12 months, the 12-month spend grows, the
 *   tier rises at once, the welcome and the referral rewards are written;
 * - refund: a cancelled order gives the spent points back (original
 *   expiry, at least 30 days) and drops its pending points;
 * - revert: a returned line takes its share back (revertPreview says it
 *   beforehand); recount: the same for units taken out before shipping;
 * - expire, recalculateTier, rewardReview, revokeReview.
 */
class LoyaltyService
{
    /** The member's account, opened on first use. */
    public function account(User $user): LoyaltyAccount
    {
        return LoyaltyAccount::query()->firstOrCreate(
            ['user_id' => $user->getKey()],
            ['tier' => LoyaltyTier::Member, 'spend_12m' => 0, 'balance_available' => 0, 'balance_pending' => 0],
        );
    }

    /** The earning rate at this moment (written on the order as points_rate). */
    public function rate(?User $user): float
    {
        if ($user === null) {
            return LoyaltyTier::Member->rate();
        }

        $account = LoyaltyAccount::query()->where('user_id', $user->getKey())->first();

        return ($account?->tier ?? LoyaltyTier::Member)->rate();
    }

    /** floor(base × rate ÷ 10 TL), once per order. */
    public function pointsFor(int $base, float|string $rate): int
    {
        if ($base <= 0) {
            return 0;
        }

        return BigDecimal::of($base)->multipliedBy((string) $rate)->dividedBy(1000, 0, RoundingMode::Down)->toInt();
    }

    /**
     * Reserves the points an order pays with (status spent, order_id). The
     * earnings are used FIFO, the earliest expiry first.
     *
     * @throws LoyaltyException when the balance does not cover them
     */
    public function spend(User $user, int $points, Order $order): ?PointEntry
    {
        if ($points <= 0) {
            return null;
        }

        return DB::transaction(function () use ($user, $points, $order): PointEntry {
            $key = 'spend:order:'.$order->getKey();
            $existing = PointEntry::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return $existing;
            }

            $earnings = PointEntry::query()
                ->where('user_id', $user->getKey())
                ->available()
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->fifo()
                ->lockForUpdate()
                ->get();

            if ((int) $earnings->sum('remaining') < $points) {
                throw LoyaltyException::notEnoughPoints();
            }

            $spend = PointEntry::query()->create([
                'user_id' => $user->getKey(),
                'type' => PointEntryType::Spend,
                'status' => PointEntryStatus::Spent,
                'points' => -$points,
                'remaining' => 0,
                'order_id' => $order->getKey(),
                'idempotency_key' => $key,
                'meta' => ['order_number' => $order->number],
            ]);

            $this->consume($earnings, $spend, $points);
            $this->sync($user);

            return $spend;
        });
    }

    /** The order's points as pending, once its payment is in (card at once, transfer on arrival, cash at the door). */
    public function earnPending(Order $order): ?PointEntry
    {
        if ($order->user_id === null) {
            return null;
        }

        $order->loadMissing('items.product');
        $points = $this->pointsFor($order->pointsBase(), $order->points_rate ?? LoyaltyTier::Member->rate());

        if ($points <= 0) {
            return null;
        }

        return DB::transaction(function () use ($order, $points): PointEntry {
            $key = 'earn_order:order:'.$order->getKey();
            $entry = PointEntry::query()->where('idempotency_key', $key)->first();

            if ($entry !== null) {
                return $entry;
            }

            $entry = PointEntry::query()->create([
                'user_id' => $order->user_id,
                'type' => PointEntryType::EarnOrder,
                'status' => PointEntryStatus::Pending,
                'points' => $points,
                'remaining' => 0,
                'order_id' => $order->getKey(),
                'idempotency_key' => $key,
                'meta' => ['order_number' => $order->number],
            ]);

            $this->sync($order->user_id);

            return $entry;
        });
    }

    /**
     * Orders delivered more than return_window_days ago, without an open
     * return, whose points wait: the daily loyalty:release job.
     */
    public function finalizeDue(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $cutoff = $now->copy()->subDays((int) config('loyalty.return_window_days', 14));
        $count = 0;

        Order::query()
            ->whereNull('finalized_at')
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '<=', $cutoff)
            ->whereDoesntHave('returns', fn ($query) => $query->whereIn('status', ['requested', 'in_transit', 'inspecting']))
            ->orderBy('id')
            ->each(function (Order $order) use (&$count): void {
                if ($this->finalize($order)) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * The order is final: its points become available for expiry_months,
     * the 12-month spend grows and the tier rises the moment it is reached;
     * the welcome reward (first final order) and the referrer's reward follow.
     */
    public function finalize(Order $order): bool
    {
        $events = [];

        $done = DB::transaction(function () use ($order, &$events): bool {
            $order = Order::query()->with(['items.product', 'user'])->whereKey($order->getKey())->lockForUpdate()->first();

            if ($order === null || $order->finalized_at !== null) {
                return false;
            }

            $now = now();
            $order->forceFill(['finalized_at' => $now])->save();
            $user = $order->user;

            if ($user === null) {
                return true;
            }

            $earned = 0;

            PointEntry::query()
                ->where('order_id', $order->getKey())
                ->where('type', PointEntryType::EarnOrder)
                ->where('status', PointEntryStatus::Pending)
                ->get()
                ->each(function (PointEntry $entry) use ($now, &$earned): void {
                    $entry->forceFill([
                        'status' => PointEntryStatus::Available,
                        'remaining' => $entry->points,
                        'available_at' => $now,
                        'expires_at' => $this->expiry($now),
                    ])->save();
                    $earned += $entry->points;
                });

            /* An order given back whole earns nothing, and is not the first one either. */
            $isFirst = $order->status !== OrderStatus::Returned && ! Order::query()
                ->where('user_id', $user->getKey())
                ->whereKeyNot($order->getKey())
                ->whereNotNull('finalized_at')
                ->where('status', '!=', OrderStatus::Returned)
                ->exists();

            if ($isFirst) {
                $earned += $this->award($user, PointEntryType::Welcome, (int) config('loyalty.welcome'), 'welcome:user:'.$user->getKey(), $order);
                $events = array_merge($events, $this->rewardReferral($order, $user));
            }

            $account = $this->account($user);
            $spend = $this->recalculateSpend($user);
            $reached = LoyaltyTier::forSpend($spend);

            if ($reached->threshold() > $account->tier->threshold()) {
                $account->forceFill([
                    'tier' => $reached,
                    'tier_valid_until' => $now->copy()->addYear()->endOfYear()->toDateString(),
                ])->save();
                $events[] = new TierUpgraded($user, $reached->value);
            }

            $this->sync($user);

            if ($earned > 0) {
                array_unshift($events, new PointsEarned($user, $earned, $order));
            }

            return true;
        });

        foreach ($events as $event) {
            event($event);
        }

        return $done;
    }

    /**
     * A cancelled order (before shipping): the points it spent come back
     * with their own expiry (at least refund_grace_days ahead) and its
     * pending points are dropped. Safe to call twice.
     */
    public function refund(Order $order): void
    {
        if ($order->user_id === null) {
            return;
        }

        DB::transaction(function () use ($order): void {
            $spends = PointEntry::query()
                ->where('order_id', $order->getKey())
                ->where('type', PointEntryType::Spend)
                ->with('redemptions')
                ->get();

            /* What a line taken out of the order gave back already (with the latest expiry) does not come back twice. */
            $given = (int) PointEntry::query()
                ->where('order_id', $order->getKey())
                ->where('type', PointEntryType::Refund)
                ->where('idempotency_key', 'not like', 'refund:spend:%')
                ->sum('points');

            foreach ($spends as $spend) {
                $earnings = PointEntry::query()->whereIn('id', $spend->redemptions->pluck('earn_entry_id'))->get()->keyBy('id');
                $latestFirst = $spend->redemptions->sortByDesc(
                    fn (PointRedemption $redemption): int => $earnings->get($redemption->earn_entry_id)?->expires_at?->getTimestamp() ?? PHP_INT_MAX,
                );

                foreach ($latestFirst as $redemption) {
                    $covered = min($given, (int) $redemption->points);
                    $given -= $covered;
                    $this->giveBack(
                        $spend,
                        (int) $redemption->points - $covered,
                        'refund:spend:'.$spend->getKey().':earn:'.$redemption->earn_entry_id,
                        $earnings->get($redemption->earn_entry_id)?->expires_at,
                    );
                }
            }

            PointEntry::query()
                ->where('order_id', $order->getKey())
                ->where('type', PointEntryType::EarnOrder)
                ->where('status', PointEntryStatus::Pending)
                ->get()
                ->each(fn (PointEntry $entry) => $entry->forceFill(['status' => PointEntryStatus::Cancelled])->save());

            $this->sync($order->user_id);
        });
    }

    /**
     * A returned line (quantity units, already marked on it as returned;
     * reference: the return, so a repeated call writes nothing). Both sides
     * are counted on every unit given back so far, so lines returned one
     * after the other add up to the whole: its share of the spent points
     * comes back; before the order is final its pending points become those
     * of the units kept, after it the line's points are taken back (never
     * below zero) and the 12-month spend is recounted.
     */
    public function revert(OrderItem $item, int $quantity, string $reference): void
    {
        $order = Order::query()->with('items.product')->find($item->order_id);

        if ($order === null || $order->user_id === null || $quantity <= 0) {
            return;
        }

        $points = $this->givenBackShares($order, [(int) $item->getKey() => $quantity], counted: true);

        if (! $points['moves']) {
            return;
        }

        $key = 'revert:'.$reference.':item:'.$item->getKey();

        DB::transaction(function () use ($order, $points, $key): void {
            if (PointEntry::query()->whereIn('idempotency_key', [$key.':refund', $key.':earn', $key.':adjust'])->exists()) {
                return;
            }

            $spend = PointEntry::query()->where('order_id', $order->getKey())->where('type', PointEntryType::Spend)->with('redemptions')->first();

            if ($spend !== null) {
                $latest = PointEntry::query()->whereIn('id', $spend->redemptions->pluck('earn_entry_id'))->max('expires_at');
                $this->giveBack($spend, $points['returned'], $key.':refund', $latest !== null ? CarbonImmutable::parse($latest) : null);
            }

            if ($this->replacePending($order, $points['kept'], $key.':earn')) {
                /* The order is not final: its points wait at their new count. */
            } elseif ($order->finalized_at !== null) {
                $this->takeBack($order->user_id, $points['taken'], $key.':adjust', $order, ['order_number' => $order->number]);
                $this->recalculateSpend(User::query()->findOrFail($order->user_id));
            }

            $this->sync($order->user_id);
        });
    }

    /**
     * What giving units back does to the points, for the pages that say it
     * before revert() does it: taken are the points they earned, returned
     * those they were paid with. counted: the units are marked as returned
     * on their lines already.
     *
     * @param  array<int, int>  $quantities  order item id => units
     * @return array{taken: int, returned: int}
     */
    public function revertPreview(Order $order, array $quantities, bool $counted = false): array
    {
        if ($order->user_id === null) {
            return ['taken' => 0, 'returned' => 0];
        }

        $order->loadMissing('items.product');

        return array_intersect_key($this->givenBackShares($order, $quantities, $counted), ['taken' => true, 'returned' => true]);
    }

    /**
     * The points the order earns, less those of the units given back and of
     * these units on their way back.
     *
     * @param  array<int, int>  $returning  order item id => units
     */
    public function pointsKept(Order $order, array $returning = []): int
    {
        $order->loadMissing('items.product');

        return $this->givenBackShares($order, $returning, counted: false)['kept'];
    }

    /**
     * Units taken out of an order before they were sent, or a product added
     * to it. The order carries its new figures already, so the points that
     * no longer pay for it come back (pointsBack) and its pending points are
     * counted again. reference: the change, so a repeated call writes nothing.
     */
    public function recount(Order $order, int $pointsBack, string $reference): void
    {
        if ($order->user_id === null) {
            return;
        }

        $order->load('items.product');

        DB::transaction(function () use ($order, $pointsBack, $reference): void {
            $key = 'recount:'.$reference;
            $spend = PointEntry::query()->where('order_id', $order->getKey())->where('type', PointEntryType::Spend)->with('redemptions')->first();

            if ($spend !== null) {
                $latest = PointEntry::query()->whereIn('id', $spend->redemptions->pluck('earn_entry_id'))->max('expires_at');
                $this->giveBack($spend, $pointsBack, $key.':refund', $latest !== null ? CarbonImmutable::parse($latest) : null);
            }

            $this->replacePending($order, $this->pointsFor($order->pointsBase(), $order->points_rate ?? LoyaltyTier::Member->rate()), $key.':earn');
            $this->sync($order->user_id);
        });
    }

    /** Available points past their expiry lapse (the daily loyalty:expire job). Returns the points expired. */
    public function expire(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $total = 0;

        PointEntry::query()
            ->available()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->orderBy('id')
            ->each(function (PointEntry $entry) use (&$total): void {
                DB::transaction(function () use ($entry, &$total): void {
                    $entry = PointEntry::query()->whereKey($entry->getKey())->lockForUpdate()->first();

                    if ($entry === null || $entry->remaining <= 0 || $entry->status !== PointEntryStatus::Available) {
                        return;
                    }

                    $key = 'expire:entry:'.$entry->getKey();

                    if (! PointEntry::query()->where('idempotency_key', $key)->exists()) {
                        PointEntry::query()->create([
                            'user_id' => $entry->user_id,
                            'type' => PointEntryType::Expire,
                            'status' => PointEntryStatus::Expired,
                            'points' => -$entry->remaining,
                            'remaining' => 0,
                            'order_id' => $entry->order_id,
                            'idempotency_key' => $key,
                        ]);
                    }

                    $total += $entry->remaining;
                    $entry->forceFill(['status' => PointEntryStatus::Expired, 'remaining' => 0])->save();
                    $this->sync($entry->user_id);
                });
            });

        return $total;
    }

    /**
     * The tier once its validity is over (1 January): the last 12 months'
     * spend decides; a tier kept or reached is valid to the end of this
     * year. Before that date nothing changes (a return never lowers it).
     */
    public function recalculateTier(User $user, ?CarbonInterface $now = null): LoyaltyTier
    {
        $now ??= now();
        $account = $this->account($user);

        if ($account->tier_valid_until !== null && $account->tier_valid_until->endOfDay()->greaterThanOrEqualTo($now)) {
            return $account->tier;
        }

        $tier = LoyaltyTier::forSpend($this->recalculateSpend($user, $now));
        $raised = $tier->threshold() > $account->tier->threshold();

        $account->forceFill([
            'tier' => $tier,
            'tier_valid_until' => $tier === LoyaltyTier::Member ? null : $now->copy()->endOfYear()->toDateString(),
        ])->save();

        if ($raised) {
            TierUpgraded::dispatch($user, $tier->value);
        }

        return $tier;
    }

    /**
     * The spend of the last tier_window_months (kuruş): final orders'
     * point-earning amount, less what was returned. Cached on the account.
     */
    public function recalculateSpend(User $user, ?CarbonInterface $now = null): int
    {
        $now ??= now();
        $since = $now->copy()->subMonths((int) config('loyalty.tier_window_months', 12));
        $spend = 0;

        Order::query()
            ->with('items.product')
            ->where('user_id', $user->getKey())
            ->whereNotNull('finalized_at')
            ->where('finalized_at', '>=', $since)
            ->each(function (Order $order) use (&$spend): void {
                $base = $order->pointsBase();
                $lines = $order->items->filter(fn (OrderItem $item): bool => $item->product?->type !== ProductType::GiftCard);
                $earning = (int) $lines->sum('line_total');
                $returned = (int) $lines->sum(fn (OrderItem $item): int => (int) $item->returned_quantity * (int) $item->unit_price);
                $spend += $earning > 0 ? $base - intdiv($base * min($returned, $earning), $earning) : $base;
            });

        $this->account($user)->forceFill(['spend_12m' => max(0, $spend)])->save();

        return max(0, $spend);
    }

    /**
     * Birthday points (decision 0099): on the day, once a year, the tier's
     * birthday points go to a member whose birth date has been on file for
     * 30 days. Born on 29 February: 28 February in the years that have no
     * 29th. Idempotent per user and year. Returns the points written.
     */
    public function awardBirthdays(?CarbonInterface $now = null): int
    {
        $today = CarbonImmutable::instance($now ?? now())->startOfDay();
        $total = 0;

        User::query()
            ->where('is_admin', false)
            ->whereNull('deletion_requested_at')
            ->whereNotNull('birth_date')
            ->where('birth_date_set_at', '<=', $today->subDays(30))
            ->where(function ($query) use ($today): void {
                $query->where(fn ($same) => $same->whereMonth('birth_date', $today->month)->whereDay('birth_date', $today->day));

                if ($today->month === 2 && $today->day === 28 && ! $today->isLeapYear()) {
                    $query->orWhere(fn ($leapDay) => $leapDay->whereMonth('birth_date', 2)->whereDay('birth_date', 29));
                }
            })
            ->orderBy('id')
            ->each(function (User $user) use ($today, &$total): void {
                $total += DB::transaction(function () use ($user, $today): int {
                    $points = $this->award(
                        $user,
                        PointEntryType::Birthday,
                        $this->account($user)->tier->birthdayPoints(),
                        'birthday:user:'.$user->getKey().':'.$today->year,
                        meta: ['year' => $today->year],
                    );
                    $this->sync($user);

                    return $points;
                });
            });

        return $total;
    }

    /**
     * Empty jars checked at the workshop (the "Boş Kap Gönder" request):
     * container points for each jar, once per request. Returns the points
     * written; nothing when the request has been rewarded already.
     */
    public function awardContainers(User $user, int $jars, Model $request): int
    {
        if ($jars < 1) {
            return 0;
        }

        return DB::transaction(function () use ($user, $jars, $request): int {
            $points = $this->award(
                $user,
                PointEntryType::Container,
                $jars * (int) config('loyalty.container'),
                'container:'.$request->getMorphClass().':'.$request->getKey(),
                meta: ['jars' => $jars],
                model: $request,
            );
            $this->sync($user);

            return $points;
        });
    }

    /**
     * 1 January: every tier whose validity ended is worked out again from
     * the last 12 months' spend (recalculateTier does nothing before that
     * date). Returns how many accounts changed their tier.
     */
    public function renewTiers(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $changed = 0;

        LoyaltyAccount::query()
            ->whereNotNull('tier_valid_until')
            ->whereDate('tier_valid_until', '<', $now->toDateString())
            ->with('user')
            ->orderBy('id')
            ->each(function (LoyaltyAccount $account) use ($now, &$changed): void {
                if ($account->user === null) {
                    return;
                }

                $before = $account->tier;

                if ($this->recalculateTier($account->user, $now) !== $before) {
                    $changed++;
                }
            });

        return $changed;
    }

    /**
     * The 12-month window moves a day each day: the spend kept on each
     * account (the card on Hesabım) is worked out again. Returns the number
     * of accounts looked at.
     */
    public function refreshSpend(?CarbonInterface $now = null): int
    {
        $count = 0;

        LoyaltyAccount::query()
            ->where('spend_12m', '>', 0)
            ->with('user')
            ->orderBy('id')
            ->each(function (LoyaltyAccount $account) use ($now, &$count): void {
                if ($account->user !== null) {
                    $this->recalculateSpend($account->user, $now);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * A published review's reward (decision 0102): 25 points, 50 with a
     * photo, at most review_monthly_cap rewarded reviews a calendar month;
     * the order's first published review also brings a single-use coupon.
     * A guest review goes to the account with the order's e-mail. Returns
     * the points written.
     */
    public function rewardReview(Review $review): int
    {
        $events = [];

        $points = DB::transaction(function () use ($review, &$events): int {
            $review = Review::query()->with(['order', 'product', 'user'])->whereKey($review->getKey())->lockForUpdate()->first();

            if ($review === null || $review->status !== ReviewStatus::Published || $review->rewarded_points > 0 || $review->reward_coupon_id !== null) {
                return 0;
            }

            $user = $review->user ?? ($review->order !== null ? User::query()->where('email', $review->order->email)->first() : null);
            $month = ($review->published_at ?? now())->toImmutable();

            if ($user !== null) {
                $rewarded = Review::query()
                    ->where('user_id', $user->getKey())
                    ->whereKeyNot($review->getKey())
                    ->where(fn ($query) => $query->where('rewarded_points', '>', 0)->orWhereNotNull('reward_coupon_id'))
                    ->whereBetween('published_at', [$month->startOfMonth(), $month->endOfMonth()])
                    ->count();

                if ($rewarded >= (int) config('loyalty.review_monthly_cap', 5)) {
                    return 0;
                }
            }

            $hasPhoto = is_array($review->photos) && $review->photos !== [];
            $points = $user !== null ? (int) config($hasPhoto ? 'loyalty.review_photo_points' : 'loyalty.review_points') : 0;

            if ($points > 0) {
                $this->award($user, PointEntryType::Review, $points, 'review:review:'.$review->getKey(), $review->order, [
                    'product' => $review->product?->getTranslations('name') ?? [],
                    'photo' => $hasPhoto,
                ], $review);
            }

            $coupon = null;
            $firstOfOrder = $review->order_id !== null && ! Review::query()
                ->where('order_id', $review->order_id)
                ->whereKeyNot($review->getKey())
                ->whereNotNull('reward_coupon_id')
                ->exists();

            if ($firstOfOrder) {
                $coupon = Coupon::query()->create([
                    'code' => 'YORUM-'.Str::upper(Str::random(6)),
                    'type' => CouponType::Percent,
                    'value' => (int) config('loyalty.review_coupon_percent', 10),
                    'min_basket' => (int) config('loyalty.review_coupon_min', 50000),
                    'expires_at' => now()->addDays((int) config('loyalty.review_coupon_days', 30))->endOfDay(),
                    'usage_limit' => 1,
                    'per_user_limit' => 1,
                    'single_use' => true,
                    'user_id' => $user?->getKey(),
                    'order_id' => $review->order_id,
                    'source' => CouponSource::Review,
                    'is_active' => true,
                ]);
            }

            $review->forceFill(['rewarded_points' => $points, 'reward_coupon_id' => $coupon?->getKey()])->save();

            if ($user !== null) {
                $this->sync($user);

                if ($points > 0) {
                    $events[] = new PointsEarned($user, $points, $review->order);
                }

                if ($coupon !== null) {
                    $events[] = new CouponAssigned($coupon, $user);
                }
            }

            return $points;
        });

        foreach ($events as $event) {
            event($event);
        }

        return $points;
    }

    /** A review removed after it was rewarded: its points are taken back (never below zero), an unused coupon is closed. */
    public function revokeReview(Review $review): void
    {
        DB::transaction(function () use ($review): void {
            $entry = PointEntry::query()->where('idempotency_key', 'review:review:'.$review->getKey())->first();

            if ($entry !== null) {
                $this->takeBack($entry->user_id, (int) $entry->points, 'adjust:review:'.$review->getKey(), null, ['review' => $review->getKey()]);
                $this->sync($entry->user_id);
            }

            if ($review->reward_coupon_id !== null) {
                Coupon::query()->whereKey($review->reward_coupon_id)->where('used_count', 0)->update(['is_active' => false]);
            }
        });
    }

    /** Rebuilds the account's balances from the ledger. */
    public function sync(User|int $user): LoyaltyAccount
    {
        $id = $user instanceof User ? (int) $user->getKey() : $user;
        $account = LoyaltyAccount::query()->firstOrCreate(['user_id' => $id], ['tier' => LoyaltyTier::Member]);

        $account->forceFill([
            'balance_available' => (int) PointEntry::query()->where('user_id', $id)->where('status', PointEntryStatus::Available)->sum('remaining'),
            'balance_pending' => (int) PointEntry::query()->where('user_id', $id)->where('status', PointEntryStatus::Pending)->sum('points'),
        ])->save();

        return $account;
    }

    /**
     * Writes an available reward (welcome, referral, review); nothing when
     * the key was used. Returns the points written.
     *
     * @param  array<string, mixed>  $meta
     */
    private function award(User $user, PointEntryType $type, int $points, string $key, ?Order $order = null, array $meta = [], ?Model $model = null): int
    {
        if ($points <= 0 || PointEntry::query()->where('idempotency_key', $key)->exists()) {
            return 0;
        }

        PointEntry::query()->create([
            'user_id' => $user->getKey(),
            'type' => $type,
            'status' => PointEntryStatus::Available,
            'points' => $points,
            'remaining' => $points,
            'expires_at' => $this->expiry(now()),
            'available_at' => now(),
            'order_id' => $order?->getKey(),
            'source_type' => $model?->getMorphClass(),
            'source_id' => $model?->getKey(),
            'idempotency_key' => $key,
            'meta' => $meta === [] ? null : $meta,
        ]);

        return $points;
    }

    /**
     * The referrer's reward at the friend's first final order: once, at
     * most referral_yearly_cap a year, never for the referrer's own order,
     * address or card.
     *
     * @return list<object>
     */
    private function rewardReferral(Order $order, User $user): array
    {
        if ($user->referred_by_id === null || (int) $user->referred_by_id === (int) $user->getKey()) {
            return [];
        }

        $referral = Referral::query()
            ->where('referrer_id', $user->referred_by_id)
            ->where(fn ($query) => $query->where('referred_user_id', $user->getKey())->orWhere('referred_email', $user->email))
            ->whereIn('status', [ReferralStatus::Opened, ReferralStatus::Pending])
            ->first();
        $referrer = User::query()->with(['addresses', 'paymentMethods'])->find($user->referred_by_id);

        if ($referral === null || $referrer === null) {
            return [];
        }

        $referral->forceFill(['referred_user_id' => $user->getKey(), 'order_id' => $order->getKey(), 'delivered_at' => $order->delivered_at ?? now()]);

        if ($this->sameHousehold($order, $referrer)) {
            $referral->forceFill(['status' => ReferralStatus::Cancelled])->save();

            return [];
        }

        $thisYear = PointEntry::query()
            ->where('user_id', $referrer->getKey())
            ->where('type', PointEntryType::Referral)
            ->where('created_at', '>=', now()->startOfYear())
            ->count();

        if ($thisYear >= (int) config('loyalty.referral_yearly_cap', 10)) {
            $referral->forceFill(['status' => ReferralStatus::Pending])->save();

            return [];
        }

        $points = $this->award($referrer, PointEntryType::Referral, (int) config('loyalty.referral'), 'referral:referral:'.$referral->getKey(), null, [
            'friend' => $user->short_name,
        ], $referral);

        $referral->forceFill(['status' => ReferralStatus::Rewarded, 'points' => $points, 'rewarded_at' => now()])->save();
        $this->sync($referrer);

        return $points > 0 ? [new ReferralRewarded($referral, $points)] : [];
    }

    /** The friend's order goes to the referrer's own address or is paid with the referrer's card. */
    private function sameHousehold(Order $order, User $referrer): bool
    {
        $normalize = fn (?string $text): string => Str::of((string) $text)->lower()->replaceMatches('/[^\pL\pN]+/u', '')->toString();
        $line = $normalize(($order->shipping_address['line'] ?? '').($order->shipping_address['district'] ?? ''));

        foreach ($referrer->addresses as $address) {
            if ($line !== '' && $normalize($address->line.($address->district?->name ?? '')) === $line) {
                return true;
            }
        }

        $payment = $order->payments()->whereNotNull('card_last4')->latest('id')->first();

        return $payment !== null && $referrer->paymentMethods->contains(
            fn ($method): bool => $method->last4 === $payment->card_last4 && Str::lower((string) $method->brand) === Str::lower((string) $payment->card_brand),
        );
    }

    /**
     * How the points follow units given back, counted on every unit
     * returned so far: whether these move anything, the spent points they
     * bring back (returned), the earned points they take away (taken) and
     * those the order keeps after them (kept). A gift card neither earns
     * nor is paid with points. A product added later (OrderAddOns) earned
     * on its own full price; the coupon and the points paid for the rest.
     *
     * @param  array<int, int>  $quantities  order item id => units
     * @param  bool  $counted  the units are marked as returned on their lines already
     * @return array{moves: bool, returned: int, taken: int, kept: int}
     */
    private function givenBackShares(Order $order, array $quantities, bool $counted): array
    {
        $earning = $order->items->filter(fn (OrderItem $line): bool => $line->product?->type !== ProductType::GiftCard);
        [$added, $own] = $earning->partition(fn (OrderItem $line): bool => $line->isAddOn());
        [$worth, $before, $after] = $this->valueGivenBack($own, $quantities, $counted);
        [$addedWorth, $addedBefore, $addedAfter] = $this->valueGivenBack($added, $quantities, $counted);
        $rate = $order->points_rate ?? LoyaltyTier::Member->rate();
        $earned = $this->pointsFor($order->pointsBase() - $addedWorth, $rate);
        $addedEarned = $this->pointsFor($order->pointsBase(), $rate) - $earned;

        $share = fn (int $points, int $part, int $whole): int => $whole > 0 ? intdiv($points * $part, $whole) : 0;
        $left = fn (int $back, int $addedBack): int => $share($earned, $worth - $back, $worth) + $share($addedEarned, $addedWorth - $addedBack, $addedWorth);
        $kept = $left($after, $addedAfter);

        return [
            'moves' => $after > $before || $addedAfter > $addedBefore,
            'returned' => $share((int) $order->points_used, $after, $worth) - $share((int) $order->points_used, $before, $worth),
            'taken' => $left($before, $addedBefore) - $kept,
            'kept' => $kept,
        ];
    }

    /**
     * What some lines are worth, and how much of it was given back before
     * these units and with them, kuruş.
     *
     * @param  Collection<int, OrderItem>  $lines
     * @param  array<int, int>  $quantities
     * @return array{0: int, 1: int, 2: int}
     */
    private function valueGivenBack(Collection $lines, array $quantities, bool $counted): array
    {
        $worth = (int) $lines->sum('line_total');
        $value = (int) $lines->sum(fn (OrderItem $line): int => (int) $line->unit_price * min((int) ($quantities[(int) $line->getKey()] ?? 0), (int) $line->quantity));
        $marked = (int) $lines->sum(fn (OrderItem $line): int => (int) $line->unit_price * (int) $line->returned_quantity);
        $after = min($worth, $counted ? max($value, $marked) : $marked + $value);

        return [$worth, max(0, $after - $value), $after];
    }

    /** The order's pending points at a new count (a new entry; the old one is cancelled); false when none wait. */
    private function replacePending(Order $order, int $points, string $key): bool
    {
        $pending = PointEntry::query()
            ->where('order_id', $order->getKey())
            ->where('type', PointEntryType::EarnOrder)
            ->where('status', PointEntryStatus::Pending)
            ->get();

        if ($pending->isEmpty()) {
            return false;
        }

        if ((int) $pending->sum('points') === $points || PointEntry::query()->where('idempotency_key', $key)->exists()) {
            return true;
        }

        $pending->each(fn (PointEntry $entry) => $entry->forceFill(['status' => PointEntryStatus::Cancelled])->save());

        if ($points > 0) {
            PointEntry::query()->create([
                'user_id' => $order->user_id,
                'type' => PointEntryType::EarnOrder,
                'status' => PointEntryStatus::Pending,
                'points' => $points,
                'remaining' => 0,
                'order_id' => $order->getKey(),
                'idempotency_key' => $key,
                'meta' => ['order_number' => $order->number],
            ]);
        }

        return true;
    }

    /**
     * Points coming back after a cancel or a return: their own expiry, but
     * at least refund_grace_days ahead.
     */
    private function giveBack(PointEntry $spend, int $points, string $key, ?CarbonInterface $expiresAt): void
    {
        if ($points <= 0 || PointEntry::query()->where('idempotency_key', $key)->exists()) {
            return;
        }

        $floor = now()->addDays((int) config('loyalty.refund_grace_days', 30));
        $expiry = $expiresAt === null ? null : ($expiresAt->lessThan($floor) ? $floor : $expiresAt);

        PointEntry::query()->create([
            'user_id' => $spend->user_id,
            'type' => PointEntryType::Refund,
            'status' => PointEntryStatus::Available,
            'points' => $points,
            'remaining' => $points,
            'expires_at' => $expiry,
            'available_at' => now(),
            'order_id' => $spend->order_id,
            'idempotency_key' => $key,
            'meta' => $spend->meta,
        ]);
    }

    /**
     * Takes points back with an adjust entry, from the available ones
     * (FIFO), never below zero: what the balance does not cover is not written.
     *
     * @param  array<string, mixed>  $meta
     */
    private function takeBack(int $userId, int $points, string $key, ?Order $order, array $meta): void
    {
        if ($points <= 0 || PointEntry::query()->where('idempotency_key', $key)->exists()) {
            return;
        }

        $earnings = PointEntry::query()->where('user_id', $userId)->available()->fifo()->lockForUpdate()->get();
        $points = min($points, (int) $earnings->sum('remaining'));

        if ($points <= 0) {
            return;
        }

        $adjust = PointEntry::query()->create([
            'user_id' => $userId,
            'type' => PointEntryType::Adjust,
            'status' => PointEntryStatus::Spent,
            'points' => -$points,
            'remaining' => 0,
            'order_id' => $order?->getKey(),
            'idempotency_key' => $key,
            'meta' => $meta,
        ]);

        $this->consume($earnings, $adjust, $points);
    }

    /**
     * Uses earnings in order for a spending entry, keeping the trail.
     *
     * @param  iterable<PointEntry>  $earnings
     */
    private function consume(iterable $earnings, PointEntry $spending, int $points): void
    {
        $left = $points;

        foreach ($earnings as $earning) {
            if ($left <= 0) {
                break;
            }

            $take = min($left, (int) $earning->remaining);

            if ($take <= 0) {
                continue;
            }

            $earning->forceFill(['remaining' => $earning->remaining - $take])->save();
            PointRedemption::query()->create([
                'spend_entry_id' => $spending->getKey(),
                'earn_entry_id' => $earning->getKey(),
                'points' => $take,
            ]);
            $left -= $take;
        }
    }

    private function expiry(CarbonInterface $from): CarbonInterface
    {
        return $from->copy()->addMonths((int) config('loyalty.expiry_months', 12));
    }
}
