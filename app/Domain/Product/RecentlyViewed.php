<?php

namespace App\Domain\Product;

use App\Models\Product;
use App\Models\ProductView;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Product views (product_views): each visit to a product page is kept
 * for the visitor (the signed-in customer, else this session), for the
 * “Son Baktıklarınız” rail and the browse reminder automation
 * (docs/30-operations/40-automations.md › Baktığınız Ürün: three views in
 * seven days). A reload within half an hour counts as the same view.
 */
class RecentlyViewed
{
    /** Minutes within which a second visit to the same product is the same view. */
    public const SAME_VIEW_MINUTES = 30;

    /** How far back the rail looks, in days. */
    public const DAYS = 30;

    public function record(Product $product, ?User $user, ?string $sessionId): void
    {
        if ($user === null && blank($sessionId)) {
            return;
        }

        $recent = ProductView::query()
            ->where('product_id', $product->getKey())
            ->where(fn (Builder $query) => $this->ownedBy($query, $user, $sessionId))
            ->where('viewed_at', '>=', now()->subMinutes(self::SAME_VIEW_MINUTES))
            ->latest('viewed_at')
            ->first();

        if ($recent !== null) {
            $recent->forceFill(['viewed_at' => now(), 'user_id' => $user?->getKey() ?? $recent->user_id])->save();

            return;
        }

        ProductView::query()->create([
            'user_id' => $user?->getKey(),
            'session_id' => $sessionId,
            'product_id' => $product->getKey(),
            'viewed_at' => now(),
        ]);
    }

    /**
     * The products the visitor looked at lately, the latest first, without
     * the one on the page; only those still shown in the shop.
     *
     * @return Collection<int, Product>
     */
    public function products(?User $user, ?string $sessionId, ?Product $except = null, int $limit = 8): Collection
    {
        if ($user === null && blank($sessionId)) {
            return new Collection;
        }

        $ids = ProductView::query()
            ->where(fn (Builder $query) => $this->ownedBy($query, $user, $sessionId))
            ->when($except !== null, fn (Builder $query) => $query->where('product_id', '!=', $except->getKey()))
            ->where('viewed_at', '>=', now()->subDays(self::DAYS))
            ->selectRaw('product_id, MAX(viewed_at) as last_viewed')
            ->groupBy('product_id')
            ->orderByDesc('last_viewed')
            ->limit($limit)
            ->pluck('product_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($ids === []) {
            return new Collection;
        }

        $products = Product::query()->visible()->withCardData()->whereKey($ids)->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (int $id): ?Product => $products->get($id), $ids))));
    }

    /** @param  Builder<ProductView>  $query */
    private function ownedBy(Builder $query, ?User $user, ?string $sessionId): void
    {
        if ($user !== null) {
            $query->where('user_id', $user->getKey());

            if (filled($sessionId)) {
                $query->orWhere(fn (Builder $guest) => $guest->whereNull('user_id')->where('session_id', $sessionId));
            }

            return;
        }

        $query->whereNull('user_id')->where('session_id', $sessionId);
    }
}
