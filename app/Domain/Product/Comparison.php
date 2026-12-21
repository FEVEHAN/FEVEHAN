<?php

namespace App\Domain\Product;

use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection;

/**
 * The comparison list (decision 0151; pages_shop.py › compare): up to
 * four products a visitor wants side by side. It lives in the session, so
 * it needs no account and leaves with the visit; the products are read
 * fresh each time, so a product that was withdrawn drops out of the list
 * by itself. A gift card is not compared (it has no scent, size or burn
 * time to set against).
 */
final class Comparison
{
    public const MAX = 4;

    private const KEY = 'compare';

    public function __construct(private Session $session) {}

    /** @return list<int> product ids, oldest first */
    public function ids(): array
    {
        return array_values(array_map('intval', (array) $this->session->get(self::KEY, [])));
    }

    public function count(): int
    {
        return count($this->ids());
    }

    public function has(Product $product): bool
    {
        return in_array($product->getKey(), $this->ids(), true);
    }

    /**
     * Adds a product. Returns false when the list is full (the visitor
     * removes one first); adding what is there already is a no-op.
     */
    public function add(Product $product): bool
    {
        if ($product->type === ProductType::GiftCard) {
            return false;
        }

        $ids = $this->ids();

        if (in_array($product->getKey(), $ids, true)) {
            return true;
        }

        if (count($ids) >= self::MAX) {
            return false;
        }

        $this->session->put(self::KEY, [...$ids, $product->getKey()]);

        return true;
    }

    public function remove(int $id): void
    {
        $this->session->put(self::KEY, array_values(array_diff($this->ids(), [$id])));
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    /** @return Collection<int, Product> the products still on sale, in the order they were added */
    public function products(): Collection
    {
        $ids = $this->ids();

        if ($ids === []) {
            return new Collection;
        }

        $found = Product::query()->visible()->withCardData()->with(['scentFamily', 'notes'])->whereIn('id', $ids)->get()->keyBy('id');
        $products = new Collection(array_values(array_filter(array_map(fn (int $id): ?Product => $found->get($id), $ids))));

        // What dropped out (withdrawn, unpublished) leaves the list too.
        if ($products->count() !== count($ids)) {
            $this->session->put(self::KEY, $products->modelKeys());
        }

        return $products;
    }
}
