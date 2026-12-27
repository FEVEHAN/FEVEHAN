<?php

namespace App\View;

use App\Domain\Reviews\ReviewInbox;
use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * What the account shell says about the customer (<x-layouts.account>,
 * pages_account.account_page): the user block (initials, name, tier and
 * points) and the counts beside the menu links (pages_account.NAV_GROUPS):
 * orders on their way, subscriptions running, available points, usable
 * coupons, days coming up in the next three months, stock alerts and
 * products waiting for a review. One instance per request; every count is
 * one query, run once.
 */
class AccountMenu
{
    /** Days ahead a reminder counts as coming up. */
    public const UPCOMING_DAYS = 90;

    /** @var array<string, int>|null */
    private ?array $counts = null;

    public function __construct(private readonly ?User $user = null) {}

    /** The signed-in customer's menu, made once per request (kept on the request). */
    public static function forCurrentUser(): self
    {
        $user = Auth::user();
        $user = $user instanceof User ? $user : null;
        $request = request();
        $menu = $request->attributes->get(self::class);

        if (! $menu instanceof self || $menu->user?->getKey() !== $user?->getKey()) {
            $menu = new self($user);
            $request->attributes->set(self::class, $menu);
        }

        return $menu;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    /** "Gümüş Üye · 1.240 puan"; the first tier reads "Üye · 120 puan". */
    public function memberLine(): string
    {
        $account = $this->user?->loyaltyAccount;
        $tier = $account?->tier ?? LoyaltyTier::Member;

        return trans_choice('{1} :member · :points puan|[0,*] :member · :points puan', (int) ($account?->balance_available ?? 0), [
            'member' => $tier->memberLabel(),
            'points' => number_text((int) ($account?->balance_available ?? 0)),
        ]);
    }

    /**
     * The numbers beside the menu links (account-nav counts).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        $user = $this->user;

        if ($user === null) {
            return $this->counts = [];
        }

        $today = now()->startOfDay();

        return $this->counts = [
            'orders' => $user->orders()->whereIn('status', [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped])->count(),
            'subscriptions' => $user->subscriptions()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Paused])->count(),
            'points' => (int) ($user->loyaltyAccount?->balance_available ?? 0),
            'coupons' => $user->coupons()
                ->active()
                ->whereDoesntHave('redemptions', fn ($query) => $query->where('user_id', $user->getKey()))
                ->count(),
            'reminders' => $user->reminders()
                ->active()
                ->where('kind', '!=', 'refill')
                ->get()
                ->filter(fn (Reminder $reminder): bool => $reminder->nextDate()->betweenIncluded($today, $today->copy()->addDays(self::UPCOMING_DAYS)))
                ->count(),
            'stock-alerts' => $user->stockAlerts()->count(),
            'reviews' => app(ReviewInbox::class)->pendingCount($user),
        ];
    }
}
