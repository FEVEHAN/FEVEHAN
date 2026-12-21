<?php

namespace App\Domain\Product;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Favourites (decision 0116). A member's list lives in wishlists and
 * wishlist_items; a guest's on this device, in the session, and joins
 * the member's list when they sign in (App\Listeners\MergeWishlistOnLogin).
 * Each product is saved with the size and the price it had then
 * (added_price), so the list can say when the price fell.
 *
 * A member's list can be shared: a token in the address
 * (/favoriler/paylasilan/?t=…), revoked at once; a new share is a new token.
 */
class WishlistService
{
    /** The guest's list in the session: product id => [variant_id, added_price, added_at]. */
    public const SESSION_KEY = 'wishlist';

    public function __construct(private readonly Session $session) {}

    /** Is the product on the visitor's list? */
    public function contains(Product $product, ?User $user): bool
    {
        return in_array((int) $product->getKey(), $this->productIds($user), true);
    }

    /**
     * The products on the visitor's list, the latest saved first.
     *
     * @return list<int>
     */
    public function productIds(?User $user): array
    {
        if ($user === null) {
            return array_map('intval', array_keys($this->guestItems()));
        }

        return WishlistItem::query()
            ->whereHas('wishlist', fn ($query) => $query->where('user_id', $user->getKey()))
            ->latest()
            ->latest('id')
            ->pluck('product_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function count(?User $user): int
    {
        return count($this->productIds($user));
    }

    /**
     * Saves the product or takes it off again (the heart is a toggle; a
     * second press brings it back). Returns whether it is on the list now.
     */
    public function toggle(Product $product, ?ProductVariant $variant, ?User $user): bool
    {
        if ($this->contains($product, $user)) {
            $this->remove($product, $user);

            return false;
        }

        $this->add($product, $variant, $user);

        return true;
    }

    public function add(Product $product, ?ProductVariant $variant, ?User $user): void
    {
        $variant = $variant !== null && (int) $variant->product_id === (int) $product->getKey() ? $variant : null;
        $price = (int) ($variant?->price ?? $product->price ?? 0);

        if ($user === null) {
            $items = $this->guestItems();
            $items[(int) $product->getKey()] = [
                'variant_id' => $variant?->getKey(),
                'added_price' => $price,
                'added_at' => now()->toDateTimeString(),
            ];
            $this->session->put(self::SESSION_KEY, $this->newestFirst($items));

            return;
        }

        $wishlist = $this->wishlistFor($user);

        WishlistItem::query()->firstOrCreate(
            ['wishlist_id' => $wishlist->getKey(), 'product_id' => $product->getKey()],
            ['product_variant_id' => $variant?->getKey(), 'added_price' => $price],
        );
    }

    public function remove(Product $product, ?User $user): void
    {
        if ($user === null) {
            $items = $this->guestItems();
            unset($items[(int) $product->getKey()]);
            $this->session->put(self::SESSION_KEY, $items);

            return;
        }

        WishlistItem::query()
            ->where('product_id', $product->getKey())
            ->whereHas('wishlist', fn ($query) => $query->where('user_id', $user->getKey()))
            ->delete();
    }

    /**
     * What the guest saved on this device joins the member's list at sign
     * in; a product already there keeps its own date and price. Returns
     * how many products were added.
     */
    public function mergeGuestInto(User $user): int
    {
        $items = $this->guestItems();

        if ($items === []) {
            return 0;
        }

        $added = DB::transaction(function () use ($items, $user): int {
            $wishlist = $this->wishlistFor($user);
            $known = WishlistItem::query()->where('wishlist_id', $wishlist->getKey())->pluck('product_id')->map(fn ($id): int => (int) $id)->all();
            $live = Product::query()->whereKey(array_keys($items))->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $variants = ProductVariant::query()->whereKey(array_filter(array_column($items, 'variant_id')))->pluck('product_id', 'id');
            $added = 0;

            foreach ($items as $productId => $item) {
                if (in_array((int) $productId, $known, true) || ! in_array((int) $productId, $live, true)) {
                    continue;
                }

                $variantId = $item['variant_id'] ?? null;
                $variantId = $variantId !== null && (int) ($variants[$variantId] ?? 0) === (int) $productId ? (int) $variantId : null;
                $addedAt = CarbonImmutable::parse($item['added_at'] ?? now());

                $entry = new WishlistItem([
                    'wishlist_id' => $wishlist->getKey(),
                    'product_id' => (int) $productId,
                    'product_variant_id' => $variantId,
                    'added_price' => (int) ($item['added_price'] ?? 0),
                ]);
                $entry->created_at = $addedAt;
                $entry->updated_at = $addedAt;
                $entry->save();
                $added++;
            }

            return $added;
        });

        $this->session->forget(self::SESSION_KEY);

        return $added;
    }

    /**
     * The visitor's list with what each product needs on a card, the latest
     * saved first.
     *
     * @return Collection<int, WishlistEntry>
     */
    public function entries(?User $user): Collection
    {
        if ($user !== null) {
            $wishlist = $user->wishlist()->first();

            return $wishlist === null ? collect() : $this->entriesOf($wishlist);
        }

        $items = $this->guestItems();
        $products = Product::query()->published()->withCardData()->whereKey(array_keys($items))->get()->keyBy('id');

        return collect($items)
            ->filter(fn (array $item, int|string $productId): bool => $products->has($productId))
            ->map(function (array $item, int|string $productId) use ($products): WishlistEntry {
                $product = $products->get($productId);
                $variant = $product->variants->firstWhere('id', $item['variant_id'] ?? null);

                return new WishlistEntry($product, $variant, (int) ($item['added_price'] ?? 0), CarbonImmutable::parse($item['added_at'] ?? now()));
            })
            ->values();
    }

    /**
     * A shared list's products (the visitor's view: no prices of the past).
     *
     * @return Collection<int, WishlistEntry>
     */
    public function entriesOf(Wishlist $wishlist): Collection
    {
        return WishlistItem::query()
            ->where('wishlist_id', $wishlist->getKey())
            ->whereHas('product', fn ($query) => $query->published())
            ->with(['product' => fn ($query) => $query->withCardData(), 'variant'])
            ->latest()
            ->latest('id')
            ->get()
            ->map(fn (WishlistItem $item): WishlistEntry => new WishlistEntry(
                $item->product,
                $item->variant,
                (int) $item->added_price,
                CarbonImmutable::instance($item->created_at ?? now()),
            ));
    }

    /** The member's list, made on first use. */
    public function wishlistFor(User $user): Wishlist
    {
        return Wishlist::query()->firstOrCreate(['user_id' => $user->getKey()]);
    }

    /** Shares the member's list (a new token unless it is shared already). */
    public function share(User $user): Wishlist
    {
        $wishlist = $this->wishlistFor($user);

        if (filled($wishlist->share_token)) {
            return $wishlist;
        }

        do {
            $token = Str::lower(Str::random(16));
        } while (Wishlist::query()->where('share_token', $token)->exists());

        $wishlist->forceFill(['share_token' => $token, 'shared_at' => now(), 'share_opened' => 0])->save();

        return $wishlist;
    }

    /** The shared link stops working at once. */
    public function unshare(User $user): void
    {
        $user->wishlist()->first()?->forceFill(['share_token' => null, 'shared_at' => null, 'share_opened' => 0])->save();
    }

    /** A shared list by its token, its owner with it. */
    public function shared(string $token): ?Wishlist
    {
        if ($token === '' || strlen($token) > 32) {
            return null;
        }

        return Wishlist::query()->with('user')->where('share_token', $token)->first();
    }

    /** Gift cards are chosen with an amount and a recipient: never sent to the cart from the list. */
    public static function addsToCart(WishlistEntry $entry): bool
    {
        return $entry->product->type !== ProductType::GiftCard && $entry->isBuyable();
    }

    /**
     * @return array<int, array{variant_id: int|null, added_price: int, added_at: string}>
     */
    private function guestItems(): array
    {
        $items = $this->session->get(self::SESSION_KEY, []);

        return is_array($items) ? array_filter($items, 'is_array') : [];
    }

    /**
     * @param  array<int, array{variant_id: int|null, added_price: int, added_at: string}>  $items
     * @return array<int, array{variant_id: int|null, added_price: int, added_at: string}>
     */
    private function newestFirst(array $items): array
    {
        uasort($items, fn (array $a, array $b): int => strcmp((string) ($b['added_at'] ?? ''), (string) ($a['added_at'] ?? '')));

        return $items;
    }
}
