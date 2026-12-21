<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\LoadsProductsBySlug;
use App\Enums\CouponSource;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Try first (design-system/src/pages_services.py › discovery_program;
 * decision 0097): the discovery set, the scents in it, three steps, the
 * code, questions. The set and its scents come from the catalogue; the code
 * terms from config('shop.discovery'). A signed-in customer who holds an
 * active set code sees it (a personal page); everyone else sees how the
 * code arrives.
 */
class DiscoveryProgramPage implements ContentPage
{
    use LoadsProductsBySlug;

    /** The discovery set (Turkish slug). */
    public const SET = 'kesif-seti';

    /** The code terms when config('shop.discovery') does not set them: kuruş off a 220 g / 450 g candle, days it lasts. */
    public const TERMS = ['off' => 30000, 'off_large' => 40000, 'days' => 30];

    /** Whether the set can be seen in the shop: other pages speak of it only then. */
    public static function onSale(): bool
    {
        return Product::query()->visible()->where('slug->tr', self::SET)->exists();
    }

    /**
     * @return array{set: ?Product, scents: Collection<int, Product>, terms: array{off: int, off_large: int, days: int}, coupon: ?Coupon, pageKind?: string}
     */
    public function data(Request $request): array
    {
        $set = $this->productBySlug(self::SET);
        $coupon = $this->coupon($request);

        return [
            'set' => $set,
            'scents' => $this->productsBySlug(array_values((array) $set?->detail('set_items', []))),
            'terms' => self::terms(),
            'coupon' => $coupon,
            ...($coupon !== null ? ['pageKind' => 'private'] : []),
        ];
    }

    /**
     * The code terms: kuruş off a 220 g candle (off) and a 450 g candle
     * (off_large), the days the code lasts after the set order.
     *
     * @return array{off: int, off_large: int, days: int}
     */
    public static function terms(): array
    {
        $terms = (array) config('shop.discovery', self::TERMS);

        return [
            'off' => (int) ($terms['off'] ?? self::TERMS['off']),
            'off_large' => (int) ($terms['off_large'] ?? self::TERMS['off_large']),
            'days' => (int) ($terms['days'] ?? self::TERMS['days']),
        ];
    }

    /** The signed-in customer's usable set code, the one that runs out first; null for a guest. */
    private function coupon(Request $request): ?Coupon
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        return Coupon::query()
            ->active()
            ->whereBelongsTo($user)
            ->where('source', CouponSource::Set)
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->get()
            ->first(fn (Coupon $coupon): bool => $coupon->isUsable());
    }
}
