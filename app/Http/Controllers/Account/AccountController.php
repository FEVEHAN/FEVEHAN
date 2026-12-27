<?php

namespace App\Http\Controllers\Account;

use App\Domain\Reviews\ReviewInbox;
use App\Domain\Subscriptions\RefillEstimator;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PointEntry;
use App\Models\Reminder;
use App\Models\User;
use App\View\AccountMenu;
use App\View\Storefront;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The account home (pages_account.account, decision 0102): the
 * membership in one dark card, the orders on their way, then what needs
 * the customer: something about to run out, a day coming up, products
 * waiting for a review; on phones the menu again under them.
 */
class AccountController extends Controller
{
    /** How far ahead a day is worth a card on the overview. */
    public const UPCOMING_DAYS = 60;

    public function show(Request $request, RefillEstimator $refills, ReviewInbox $reviews, Storefront $storefront): View
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('loyaltyAccount');

        $openOrders = Order::query()
            ->forUser($user)
            ->ofStatus(OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped)
            ->with(['items.product.images', 'returns.items'])
            ->latestFirst()
            ->limit(5)
            ->get();

        $expiring = PointEntry::query()
            ->where('user_id', $user->getKey())
            ->expiringWithin(self::UPCOMING_DAYS)
            ->fifo()
            ->first();

        $expiringPoints = $expiring === null ? null : (int) PointEntry::query()
            ->where('user_id', $user->getKey())
            ->available()
            ->whereDate('expires_at', $expiring->expires_at)
            ->sum('remaining');

        return view('pages.account.account', [
            'user' => $user,
            'loyalty' => $user->loyaltyAccount,
            'expiring' => $expiringPoints,
            'expiresAt' => $expiring?->expires_at,
            'coupons' => AccountMenu::forCurrentUser()->counts()['coupons'] ?? 0,
            'openOrders' => $openOrders,
            'runningOut' => $refills->runningOut($user, 1)->first(),
            'upcoming' => $this->upcomingDay($user, $storefront),
            'pendingReviews' => $reviews->pendingCount($user),
        ]);
    }

    /**
     * The nearest day the customer keeps (a birthday, an occasion), with
     * the last day to order a gift when it is the shop's season.
     *
     * @return array{name: string, date: CarbonImmutable, days: int, last_order: CarbonImmutable|null}|null
     */
    private function upcomingDay(User $user, Storefront $storefront): ?array
    {
        $today = now()->toImmutable()->startOfDay();

        $reminder = $user->reminders()
            ->active()
            ->where('kind', '!=', 'refill')
            ->with('occasion')
            ->get()
            ->map(fn (Reminder $reminder): array => [$reminder, CarbonImmutable::parse($reminder->nextDate())->startOfDay()])
            ->filter(fn (array $entry): bool => $entry[1]->greaterThanOrEqualTo($today) && $entry[1]->lessThanOrEqualTo($today->addDays(self::UPCOMING_DAYS)))
            ->sortBy(fn (array $entry): int => $entry[1]->getTimestamp())
            ->first();

        if ($reminder === null) {
            return null;
        }

        [$reminder, $date] = $reminder;
        $name = (string) ($reminder->title ?: $reminder->occasion?->name);
        $season = $storefront->season();
        $lastOrder = mb_strtolower((string) $season['name']) === mb_strtolower($name) && filled($season['last_order'])
            ? CarbonImmutable::parse($season['last_order'])
            : null;

        return [
            'name' => $name,
            'date' => $date,
            'days' => (int) $today->diffInDays($date),
            'last_order' => $lastOrder !== null && $lastOrder->greaterThanOrEqualTo($today) ? $lastOrder : null,
        ];
    }
}
