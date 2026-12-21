<?php

namespace App\Domain\Subscriptions;

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\SubscriptionStatus;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Tekrar Al (pages_member.buy_again, decision 0102): what is running out
 * (RefillEstimator), the subscribe-and-save offer for a refill bought
 * often, everything bought before (most bought first, its last size and
 * day), and a few products close to the scent families bought, not
 * bought yet. The account-member area's TasteController::buyAgain draws
 * pages.account.buy-again with page().
 */
class BuyAgain
{
    /** Times a subscribable product is bought before the page offers a subscription. */
    public const OFFER_AFTER = 2;

    public const PICKS = 3;

    public function __construct(private readonly RefillEstimator $refills) {}

    /**
     * The view's data.
     *
     * @return array{runningOut: Collection<int, RefillEstimate>, offer: array{product: Product, times: int}|null, bought: Collection<int, array{item: OrderItem, times: int}>, picks: Collection<int, Product>, families: list<string>}
     */
    public function page(User $user): array
    {
        $bought = $this->bought($user);

        return [
            'runningOut' => $this->refills->runningOut($user),
            'offer' => $this->offer($user, $bought),
            'bought' => $bought,
            'picks' => $this->picks($bought),
            'families' => $this->families($bought),
        ];
    }

    /**
     * Every product bought (not cancelled, not returned whole), most bought
     * first: the latest line (its size, its day) and how many orders had it.
     *
     * @return Collection<int, array{item: OrderItem, times: int}>
     */
    public function bought(User $user): Collection
    {
        return OrderItem::query()
            ->with(['order', 'product.images', 'product.scentFamily', 'variant'])
            ->whereHas('order', fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::PendingPayment]))
            ->whereHas('product', fn ($query) => $query->where('type', '!=', ProductType::GiftCard))
            ->whereColumn('returned_quantity', '<', 'quantity')
            ->get()
            ->groupBy('product_id')
            ->map(function (Collection $lines): array {
                $latest = $lines->sortByDesc(fn (OrderItem $item): int => (int) $item->order->placed_at?->getTimestamp())->first();

                return ['item' => $latest, 'times' => $lines->pluck('order_id')->unique()->count()];
            })
            ->sortBy([
                fn (array $a, array $b): int => $b['times'] <=> $a['times'],
                fn (array $a, array $b): int => (int) $b['item']->order->placed_at?->getTimestamp() <=> (int) $a['item']->order->placed_at?->getTimestamp(),
            ])
            ->values();
    }

    /**
     * The refill bought most often without a subscription on it.
     *
     * @param  Collection<int, array{item: OrderItem, times: int}>  $bought
     * @return array{product: Product, times: int}|null
     */
    public function offer(User $user, Collection $bought): ?array
    {
        $subscribed = $user->subscriptions()
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Paused])
            ->with('variant')
            ->get()
            ->map(fn ($subscription): ?int => $subscription->variant?->product_id)
            ->filter()
            ->all();

        $row = $bought->first(fn (array $row): bool => $row['times'] >= self::OFFER_AFTER
            && $row['item']->product?->is_subscribable
            && ! in_array($row['item']->product_id, $subscribed, true));

        return $row === null ? null : ['product' => $row['item']->product, 'times' => $row['times']];
    }

    /**
     * Products in the scent families bought, not bought yet, best sellers first.
     *
     * @param  Collection<int, array{item: OrderItem, times: int}>  $bought
     * @return Collection<int, Product>
     */
    public function picks(Collection $bought): Collection
    {
        $families = $bought->map(fn (array $row): ?int => $row['item']->product?->scent_family_id)->filter()->unique()->values()->all();

        if ($families === []) {
            return collect();
        }

        return Product::query()
            ->visible()
            ->withCardData()
            ->whereIn('scent_family_id', $families)
            ->whereNotIn('id', $bought->map(fn (array $row): int => (int) $row['item']->product_id)->all())
            ->whereNotIn('type', [ProductType::GiftCard, ProductType::Refill, ...ProductType::services()])
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->limit(self::PICKS)
            ->get();
    }

    /**
     * The families the picks come from, most bought first: “odunsu”, “baharatlı”.
     *
     * @param  Collection<int, array{item: OrderItem, times: int}>  $bought
     * @return list<string>
     */
    public function families(Collection $bought): array
    {
        return $bought
            ->map(fn (array $row): ?string => $row['item']->product?->scentFamily?->name)
            ->filter()
            ->unique()
            ->take(2)
            ->map(fn (string $name): string => app()->getLocale() === 'tr' ? tr_lower($name) : mb_strtolower($name))
            ->values()
            ->all();
    }
}
