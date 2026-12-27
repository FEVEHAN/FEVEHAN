<?php

namespace App\Domain\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\GiftCard;
use App\Models\LoyaltyAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use BackedEnum;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The cart: lines, quantities, the discount code, points, gift wrapping and
 * the totals (docs/30-operations/30-payments-shipping.md, 50-loyalty.md).
 *
 * A guest's cart is found by a token kept in the session (carts.session_id;
 * the session id itself changes at sign-in); a member's by user_id. The
 * token is made from the session id, so a request that ran beside the first
 * add and wrote the older session back over it does not lose the cart
 * (decision 0186). When a
 * guest signs in, the guest cart joins the member's cart the first time the
 * cart is read: equal lines add up (never past the stock), the code and the
 * gift note move over when the member's cart has none.
 *
 * Amounts are kuruş (integers); percentages and shares go through brick/money
 * so rounding is explicit: discounts half up, points always down.
 */
final class CartService
{
    public const SESSION_TOKEN = 'cart.token';

    public const SESSION_SAMPLES = 'cart.samples';

    /** Free trial sizes per order (the sample picker's data-max). */
    public const SAMPLE_LIMIT = 2;

    /** The member's coupons the code box offers, at most. */
    public const COUPON_OFFERS = 3;

    /** Upper bound of one line (a corporate order may hold more than the stepper's ten). */
    public const LINE_LIMIT = 999;

    private ?Cart $cart = null;

    private bool $resolved = false;

    /** @var Collection<int, CartLine>|null */
    private ?Collection $lines = null;

    private ?CartTotals $totals = null;

    /** @var list<array{code: string, label: string}>|null */
    private ?array $offers = null;

    /**
     * The product types the applied coupon is limited to (null: every type), set with the totals.
     *
     * @var list<string>|null
     */
    private ?array $codeProductTypes = null;

    private ?LoyaltyAccount $account = null;

    private bool $accountResolved = false;

    /** The signed-in user the cart was read for (null: a guest). */
    private int|string|null $readFor = null;

    public function __construct(private AuthFactory $auth, private Session $session) {}

    /** The current cart; with $create, one is opened when there is none yet. */
    public function cart(bool $create = false): ?Cart
    {
        $this->followSignIn();

        if (! $this->resolved) {
            $this->cart = $this->find();
            $this->resolved = true;
        }

        if ($this->cart === null && $create) {
            $this->cart = $this->open();
        }

        return $this->cart;
    }

    /**
     * The cart's lines, oldest first; lines whose variant is gone are left out.
     *
     * @return Collection<int, CartLine>
     */
    public function lines(): Collection
    {
        $this->followSignIn();

        if ($this->lines !== null) {
            return $this->lines;
        }

        $cart = $this->cart();

        if ($cart === null) {
            return $this->lines = collect();
        }

        $items = CartItem::query()->where('cart_id', $cart->getKey())->orderBy('id')->get();
        $completeSets = $this->completeSets($items);
        $variants = ProductVariant::query()
            ->with('product.images')
            ->whereKey($items->pluck('product_variant_id')->unique()->all())
            ->get()
            ->keyBy(fn (ProductVariant $variant): int => (int) $variant->getKey());

        return $this->lines = $items
            ->map(function (CartItem $item) use ($variants, $completeSets): ?CartLine {
                $variant = $variants->get((int) $item->product_variant_id);
                $box = is_array($item->options) ? ($item->options['box']['id'] ?? null) : null;

                return $variant !== null && $variant->product !== null
                    ? $this->toLine($item, $variant, $box !== null && in_array((string) $box, $completeSets, true))
                    : null;
            })
            ->filter()
            ->values();
    }

    public function line(int $id): ?CartLine
    {
        return $this->lines()->first(fn (CartLine $line): bool => $line->id === $id);
    }

    /** The number of products in the cart (quantities added up): the header badge. */
    public function count(): int
    {
        if ($this->lines !== null) {
            return (int) $this->lines->sum('quantity');
        }

        $cart = $this->cart();

        return $cart === null ? 0 : (int) CartItem::query()->where('cart_id', $cart->getKey())->sum('quantity');
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    /** The product is in the cart (the product card writes data-in-cart). */
    public function has(Product|int $product): bool
    {
        $id = $product instanceof Product ? (int) $product->getKey() : $product;

        return $this->lines()->contains(fn (CartLine $line): bool => $line->productId === $id);
    }

    public function subtotal(): int
    {
        return (int) $this->lines()->sum(fn (CartLine $line): int => $line->total());
    }

    /**
     * Adds a variant. Options are the form's choices: gift_wrap (bool),
     * personalization ['text' => …, 'style' => …], subscription (months),
     * gift_card ['amount' => kuruş, recipient…], box ['id' => …, 'type' => kraft|wooden].
     * An equal line (same variant, same options) grows instead.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws CartException
     */
    public function add(int $variantId, int $quantity = 1, array $options = []): CartLine
    {
        $variant = ProductVariant::query()->with('product')->find($variantId);

        if ($variant === null || $variant->product === null) {
            throw CartException::unavailable();
        }

        $this->assertPurchasable($variant);

        $options = $this->cleanOptions($options);
        $options['added_price'] ??= $this->unitPrice($variant, $options);
        $quantity = max(1, min(self::LINE_LIMIT, $quantity));

        $itemId = DB::transaction(function () use ($variant, $quantity, $options): int {
            $cart = $this->cart(create: true);
            $item = $this->findItem($cart, (int) $variant->getKey(), $options);
            $held = (int) ($item?->quantity ?? 0);
            $wanted = min(self::LINE_LIMIT, $held + $quantity);
            $limit = $this->stockLimit($variant);

            if ($limit !== null && $wanted > $limit) {
                if ($held >= $limit) {
                    throw CartException::stockLimit($limit);
                }

                $wanted = $limit;
            }

            if ($item === null) {
                $item = new CartItem;
                $item->forceFill([
                    'cart_id' => $cart->getKey(),
                    'product_variant_id' => $variant->getKey(),
                    'options' => $options,
                ]);
            }

            $item->forceFill(['quantity' => $wanted])->save();
            $cart->touch();

            return (int) $item->getKey();
        });

        $this->forget();

        return $this->line($itemId) ?? throw CartException::unavailable();
    }

    /**
     * Sets a line's quantity: at least 1 (0 removes it), never past the stock.
     */
    public function update(int $lineId, int $quantity): ?CartLine
    {
        if ($quantity <= 0) {
            $this->remove($lineId);

            return null;
        }

        $item = $this->item($lineId);

        if ($item === null) {
            return null;
        }

        $variant = ProductVariant::query()->with('product')->find($item->product_variant_id);
        $limit = $variant !== null ? $this->stockLimit($variant) : null;
        $quantity = min(self::LINE_LIMIT, $quantity);

        /* A set's product is one of its kind: one unit, so the set discount stays on what was built. */
        if (is_array($item->options) && filled($item->options['box']['id'] ?? null)) {
            $quantity = 1;
        }

        if ($limit !== null) {
            $quantity = max(1, min($quantity, $limit));
        }

        $item->forceFill(['quantity' => $quantity])->save();
        $this->cart()?->touch();
        $this->forget();

        return $this->line($lineId);
    }

    /** Removes a line; returns it as it was, so “Geri Al” can put it back. */
    public function remove(int $lineId): ?CartLine
    {
        $line = $this->line($lineId);
        $item = $this->item($lineId);

        if ($item === null) {
            return null;
        }

        $item->delete();
        $this->cart()?->touch();
        $this->forget();

        return $line;
    }

    /** Puts a removed line back (“Geri Al”): the same variant, quantity and options. */
    public function restore(CartLine $line): CartLine
    {
        return $this->add($line->variantId, $line->quantity, $line->options);
    }

    /**
     * Applies a discount code or a gift card code (the same box, “İndirim
     * Kodu veya Hediye Kartı”); returns what it does (“%15 indirim”). One
     * coupon and one gift card per order: a new coupon replaces the coupon,
     * a new gift card the gift card.
     *
     * @throws CartException
     */
    public function applyCode(string $code): string
    {
        $code = $this->normalizeCode($code);

        if ($code === '') {
            throw CartException::invalidCode();
        }

        $applied = $this->resolveCode($code, $this->lines());
        $cart = $this->cart(create: true);
        $cart->forceFill([$applied['type'] === 'gift_card' ? 'gift_card_code' : 'coupon_code' => $applied['code']])->save();
        $this->forget();

        return $applied['label'];
    }

    /** Takes a code off (the tag's close button sends it); without one, every code. */
    public function removeCode(?string $code = null): void
    {
        $cart = $this->cart();

        if ($cart === null) {
            return;
        }

        $code = $code === null ? null : $this->normalizeCode($code);
        $bare = fn (?string $value): string => str_replace(['-', ' '], '', $this->normalizeCode((string) $value));
        $changes = [];

        if ($cart->coupon_code !== null && ($code === null || $this->normalizeCode((string) $cart->coupon_code) === $code)) {
            $changes['coupon_code'] = null;
        }

        if ($cart->gift_card_code !== null && ($code === null || $bare($cart->gift_card_code) === $bare($code))) {
            $changes['gift_card_code'] = null;
        }

        if ($changes !== []) {
            $cart->forceFill($changes)->save();
            $this->forget();
        }
    }

    /**
     * The signed-in member's own coupons and the codes they saved that this
     * cart can use now, the best first (x-discount-form :offers). None while
     * a coupon is applied: one goes on an order. Free shipping is offered
     * only while there is a delivery fee to take off.
     *
     * @return list<array{code: string, label: string}>
     */
    public function couponOffers(): array
    {
        $totals = $this->totals();
        $user = $this->user();
        $lines = $this->lines();

        if ($this->offers !== null) {
            return $this->offers;
        }

        if ($user === null || $totals->code !== null || $lines->isEmpty()) {
            return $this->offers = [];
        }

        return $this->offers = Coupon::query()
            ->active()
            ->where(fn (Builder $query) => $query
                ->where('user_id', $user->getAuthIdentifier())
                ->orWhereIn('id', DB::table('coupon_user')->where('user_id', $user->getAuthIdentifier())->select('coupon_id')))
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get()
            ->map(function (Coupon $coupon) use ($lines): ?array {
                try {
                    return $this->couponEffect($coupon, $lines);
                } catch (CartException) {
                    return null;
                }
            })
            ->filter(fn (?array $effect): bool => $effect !== null && ($effect['discount'] > 0 || ($effect['free_shipping'] && ! $totals->freeShipping)))
            ->sortByDesc(fn (array $effect): int => $effect['free_shipping'] ? $totals->shippingFee : $effect['discount'])
            ->take(self::COUPON_OFFERS)
            ->map(fn (array $effect): array => [
                'code' => $effect['code'],
                'label' => $effect['free_shipping'] ? __('Ücretsiz Kargo') : __(':amount İndirim', ['amount' => money($effect['discount'])]),
            ])
            ->values()
            ->all();
    }

    /**
     * “Bu siparişte kullan”: the most points the order allows (at least
     * min_redeem, at most max_redeem_share of the product amount after the coupon).
     *
     * @throws CartException
     */
    public function usePoints(bool $use): void
    {
        $cart = $this->cart();

        if ($cart === null) {
            return;
        }

        $points = 0;

        if ($use) {
            $points = $this->totals()->pointsUsable;

            if ($points === 0) {
                throw CartException::notEnoughPoints((int) config('loyalty.min_redeem'));
            }
        }

        $cart->forceFill(['points' => $points])->save();
        $this->forget();
    }

    /** The gift block: wrapping (the standard box is free), the note card (200 characters) and the gift receipt. */
    public function setGift(bool $giftWrap, ?string $message = null, bool $giftReceipt = false): void
    {
        $cart = $this->cart(create: true);
        $message = $message === null ? null : Str::limit(trim($message), (int) config('shop.gift_wrap.note_chars', 200), '');

        $cart->forceFill([
            'gift_wrap' => $giftWrap,
            'gift_message' => $message === '' ? null : $message,
            'gift_receipt' => $giftReceipt,
        ])->save();
        $this->forget();
    }

    /**
     * The free trial sizes chosen under the cart (product slugs), at most SAMPLE_LIMIT.
     *
     * @return list<string>
     */
    public function samples(): array
    {
        $samples = $this->session->get(self::SESSION_SAMPLES, []);

        return is_array($samples) ? array_values(array_filter($samples, 'is_string')) : [];
    }

    /**
     * @param  array<int, mixed>  $samples
     */
    public function setSamples(array $samples): void
    {
        $chosen = array_values(array_unique(array_filter($samples, fn (mixed $value): bool => is_string($value) && $value !== '')));

        $this->session->put(self::SESSION_SAMPLES, array_slice($chosen, 0, self::SAMPLE_LIMIT));
    }

    /** Empties the cart after the order is placed. */
    public function clear(): void
    {
        $cart = $this->cart();

        if ($cart === null) {
            return;
        }

        DB::transaction(function () use ($cart): void {
            CartItem::query()->where('cart_id', $cart->getKey())->delete();
            $cart->forceFill(['coupon_code' => null, 'gift_card_code' => null, 'points' => 0, 'gift_wrap' => false, 'gift_message' => null, 'gift_receipt' => false])->save();
        });

        $this->session->forget(self::SESSION_SAMPLES);
        $this->forget();
    }

    /**
     * Products that complete the cart (the drawer's “Tamamlayın”): the same
     * scent families first, then the best sellers; never what is already in it.
     *
     * @return Collection<int, Product>
     */
    public function recommendations(int $limit = 2): Collection
    {
        $lines = $this->lines();
        $inCart = $lines->pluck('productId')->all();
        $families = $lines->map(fn (CartLine $line): mixed => $line->product?->scent_family_id)->filter()->unique()->values()->all();

        $base = Product::query()
            ->published()
            ->withCardData()
            ->where('availability', 'available')
            ->where('type', '!=', 'gift_card')
            ->whereKeyNot($inCart);

        $picked = $families === []
            ? collect()
            : (clone $base)->whereIn('scent_family_id', $families)->orderByDesc('sales_90d')->limit($limit)->get();

        if ($picked->count() < $limit) {
            $picked = $picked->concat(
                (clone $base)->whereKeyNot($picked->pluck('id')->all())->orderByDesc('sales_90d')->limit($limit - $picked->count())->get()
            );
        }

        return $picked->values();
    }

    /** The figures of the cart (memoized until the cart changes). */
    public function totals(): CartTotals
    {
        $this->followSignIn();

        if ($this->totals !== null) {
            return $this->totals;
        }

        $lines = $this->lines();
        $cart = $this->cart();
        $account = $this->account();
        $tier = $account !== null ? (string) self::value($account->tier) : 'member';
        $balance = (int) ($account?->balance_available ?? 0);
        $threshold = (int) config('shop.free_shipping');
        $fee = (int) config('shop.shipping_fee');

        if ($lines->isEmpty() || $cart === null) {
            $empty = CartTotals::empty();

            return $this->totals = new CartTotals(
                count: 0, subtotal: 0, discount: 0, discountRate: 0.0, code: null, codeType: null, codeLabel: null,
                pointsBalance: $balance, pointsUsable: 0, pointsUsableValue: 0, pointsUsed: 0, pointsValue: 0,
                shipping: 0, freeShipping: true, giftWrap: 0, hasGiftWrap: false, giftCard: 0, total: 0, earnPoints: 0,
                threshold: $empty->threshold, shippingFee: $empty->shippingFee,
            );
        }

        $subtotal = (int) $lines->sum(fn (CartLine $line): int => $line->total());
        $count = (int) $lines->sum('quantity');

        $code = null;
        $card = null;

        if (filled($cart->coupon_code)) {
            try {
                $code = $this->resolveCode((string) $cart->coupon_code, $lines);
            } catch (CartException) {
                $code = null;
            }

            $code = ($code['type'] ?? null) === 'gift_card' ? null : $code;
        }

        if (filled($cart->gift_card_code)) {
            try {
                $card = $this->resolveCode((string) $cart->gift_card_code, $lines);
            } catch (CartException) {
                $card = null;
            }

            $card = ($card['type'] ?? null) === 'gift_card' ? $card : null;
        }

        $discount = (int) ($code['discount'] ?? 0);
        $goods = $subtotal - $discount;
        $this->codeProductTypes = $code['product_types'] ?? null;

        // Points pay for products only (not a gift card line), after the coupon.
        $pointsBase = (int) $lines->filter(fn (CartLine $line): bool => $line->earnsPoints())->sum(fn (CartLine $line): int => $line->total())
            - $discount;
        $pointValue = max(1, (int) config('loyalty.point_value'));
        $minRedeem = (int) config('loyalty.min_redeem');
        $maxValue = self::share(max(0, $pointsBase), (string) config('loyalty.max_redeem_share'), RoundingMode::Down);
        $usable = min($balance, intdiv($maxValue, $pointValue));
        $usable = $balance >= $minRedeem && $usable >= $minRedeem ? $usable : 0;
        $used = min(max(0, (int) $cart->points), $usable);
        $pointsValue = $used * $pointValue;

        $physical = $lines->contains(fn (CartLine $line): bool => $line->isPhysical());
        $waived = ! $physical
            || ($code['free_shipping'] ?? false)
            || (bool) config("loyalty.tiers.{$tier}.free_shipping", false);
        $freeShipping = $waived || $goods >= $threshold;
        $shipping = $freeShipping ? 0 : $fee;

        $boxes = $lines->map(fn (CartLine $line): ?array => is_array($line->options['box'] ?? null) ? $line->options['box'] : null)->filter()->unique('id');
        $giftWrap = $boxes->where('type', 'wooden')->count() * (int) config('shop.gift_wrap.box_price');
        $hasGiftWrap = (bool) $cart->gift_wrap || $boxes->isNotEmpty() || $lines->contains(fn (CartLine $line): bool => $line->giftWrap);

        $due = max(0, $goods - $pointsValue + $shipping + $giftWrap);
        $giftCard = min($due, (int) ($card['gift_card'] ?? 0));
        $total = $due - $giftCard;

        $earnBase = max(0, $pointsBase - $pointsValue);
        $rate = (string) config("loyalty.tiers.{$tier}.rate", 1);
        $earn = BigDecimal::of($earnBase)->multipliedBy($rate)->dividedBy(1000, 0, RoundingMode::Down)->toInt();

        return $this->totals = new CartTotals(
            count: $count,
            subtotal: $subtotal,
            discount: $discount,
            discountRate: (float) ($code['rate'] ?? 0.0),
            code: $code['code'] ?? null,
            codeType: $code['type'] ?? null,
            codeLabel: $code['label'] ?? null,
            pointsBalance: $balance,
            pointsUsable: $usable,
            pointsUsableValue: $usable * $pointValue,
            pointsUsed: $used,
            pointsValue: $pointsValue,
            shipping: $shipping,
            freeShipping: $freeShipping,
            giftWrap: $giftWrap,
            hasGiftWrap: $hasGiftWrap,
            giftCard: $giftCard,
            total: $total,
            earnPoints: $earn,
            threshold: $threshold,
            shippingFee: $fee,
            giftCardCode: $card['code'] ?? null,
            giftCardBalance: (int) ($card['gift_card'] ?? 0),
            ships: $physical,
            shippingWaived: $waived,
        );
    }

    /** The share of the code that falls on a line (data-discount-rate); 0 when the code skips it. */
    public function discountRateFor(CartLine $line): float
    {
        $totals = $this->totals();

        return $this->codeCovers($line) ? $totals->discountRate : 0.0;
    }

    /**
     * The code's amount split over the lines it applies to, kuruş (line id
     * => share; a line it skips is not listed). The shares add up to the
     * discount to the kuruş; the order keeps them on its lines, so a
     * returned product gives back what was paid for it.
     *
     * @return array<int, int>
     */
    public function discountShares(): array
    {
        $discount = $this->totals()->discount;
        $covered = $this->lines()->filter(fn (CartLine $line): bool => $this->codeCovers($line));
        $total = (int) $covered->sum(fn (CartLine $line): int => $line->total());

        if ($discount <= 0 || $total <= 0) {
            return [];
        }

        $shares = [];
        $counted = 0;
        $given = 0;

        foreach ($covered as $line) {
            $counted += $line->total();
            $shares[$line->id] = intdiv($discount * $counted, $total) - $given;
            $given += $shares[$line->id];
        }

        return $shares;
    }

    /** The code applied to the cart counts on this line (read after totals()). */
    private function codeCovers(CartLine $line): bool
    {
        return $line->isDiscountable()
            && ($this->codeProductTypes === null || in_array(self::value($line->product?->type), $this->codeProductTypes, true));
    }

    /** The member's points account, or null for a guest. */
    public function account(): ?LoyaltyAccount
    {
        $this->followSignIn();

        if (! $this->accountResolved) {
            $user = $this->user();
            $this->account = $user === null ? null : LoyaltyAccount::query()->where('user_id', $user->getAuthIdentifier())->first();
            $this->accountResolved = true;
        }

        return $this->account;
    }

    /** The member's tier name (“Gümüş”), translated; null for a guest. */
    public function tierName(): ?string
    {
        $account = $this->account();

        if ($account === null) {
            return null;
        }

        return __((string) config('loyalty.tiers.'.self::value($account->tier).'.name', ''));
    }

    /** Drops what was read, so the next call reads the cart again. */
    public function forget(): void
    {
        $this->lines = null;
        $this->totals = null;
        $this->offers = null;
    }

    /** Reads the cart afresh, e.g. after sign-in in the same request. */
    public function refresh(): void
    {
        $this->resolved = false;
        $this->cart = null;
        $this->accountResolved = false;
        $this->account = null;
        $this->forget();
    }

    private function user(): ?Authenticatable
    {
        return $this->auth->guard()->user();
    }

    /**
     * Signing in or out within the same request (login form, tests) changes
     * whose cart this is: what was read for the previous visitor is dropped,
     * so the next read finds (and merges into) the member's cart.
     */
    private function followSignIn(): void
    {
        $current = $this->user()?->getAuthIdentifier();

        if ($current !== $this->readFor) {
            if ($this->resolved || $this->accountResolved) {
                $this->refresh();
            }

            $this->readFor = $current;
        }
    }

    private function find(): ?Cart
    {
        $user = $this->user();
        $guest = $this->guestCart();

        if ($user === null) {
            return $guest;
        }

        $own = Cart::query()->where('user_id', $user->getAuthIdentifier())->latest('id')->first();

        if ($guest === null || ($own !== null && $guest->is($own))) {
            return $own;
        }

        return $this->merge($guest, $own, $user);
    }

    private function guestCart(): ?Cart
    {
        $token = $this->session->get(self::SESSION_TOKEN);
        $kept = is_string($token) && $token !== '';

        if (! $kept) {
            /* A browser that sent no session cookie has no cart yet: nothing to look for. */
            if (! request()->hasCookie((string) config('session.cookie'))) {
                return null;
            }

            $token = $this->tokenOfSession();
        }

        $cart = Cart::query()->where('session_id', $token)->whereNull('user_id')->latest('id')->first();

        if ($cart !== null && ! $kept) {
            $this->session->put(self::SESSION_TOKEN, $token);
        }

        return $cart;
    }

    /** The token a cart opened in this session gets; the session id itself is not stored with the cart. */
    private function tokenOfSession(): string
    {
        return substr(hash_hmac('sha256', 'cart|'.$this->session->getId(), (string) config('app.key')), 0, 40);
    }

    private function open(): Cart
    {
        $user = $this->user();
        $cart = new Cart;
        $cart->forceFill([
            'user_id' => $user?->getAuthIdentifier(),
            'session_id' => $this->token(),
            'email' => $user?->email ?? null,
            'locale' => app()->getLocale(),
            'points' => 0,
            'gift_wrap' => false,
        ])->save();

        return $cart;
    }

    private function token(): string
    {
        $token = $this->session->get(self::SESSION_TOKEN);

        if (! is_string($token) || $token === '') {
            $token = $this->tokenOfSession();
            $this->session->put(self::SESSION_TOKEN, $token);
        }

        return $token;
    }

    /**
     * The guest's cart joins the member's: equal lines add up within the
     * stock, the rest moves over; the member's code, points and note win.
     */
    private function merge(Cart $guest, ?Cart $own, Authenticatable $user): Cart
    {
        $merged = DB::transaction(function () use ($guest, $own, $user): Cart {
            if ($own === null) {
                $guest->forceFill(['user_id' => $user->getAuthIdentifier(), 'email' => $guest->email ?? $user->email ?? null])->save();

                return $guest;
            }

            $items = CartItem::query()->where('cart_id', $guest->getKey())->get();
            $variants = ProductVariant::query()->with('product')->whereKey($items->pluck('product_variant_id')->unique()->all())->get()->keyBy(fn (ProductVariant $variant): int => (int) $variant->getKey());

            foreach ($items as $item) {
                $options = is_array($item->options) ? $item->options : [];
                $match = $this->findItem($own, (int) $item->product_variant_id, $options);
                $variant = $variants->get((int) $item->product_variant_id);

                if ($match === null) {
                    $item->forceFill(['cart_id' => $own->getKey()])->save();

                    continue;
                }

                $quantity = min(self::LINE_LIMIT, (int) $match->quantity + (int) $item->quantity);
                $limit = $variant !== null ? $this->stockLimit($variant) : null;

                $match->forceFill(['quantity' => $limit !== null ? max(1, min($quantity, $limit)) : $quantity])->save();
                $item->delete();
            }

            $own->forceFill([
                'coupon_code' => $own->coupon_code ?? $guest->coupon_code,
                'gift_card_code' => $own->gift_card_code ?? $guest->gift_card_code,
                'gift_message' => $own->gift_message ?? $guest->gift_message,
                'gift_wrap' => (bool) $own->gift_wrap || (bool) $guest->gift_wrap,
                'gift_receipt' => (bool) $own->gift_receipt || (bool) $guest->gift_receipt,
            ])->save();
            $own->touch();
            $guest->delete();

            return $own;
        });

        $this->session->forget(self::SESSION_TOKEN);

        return $merged;
    }

    private function item(int $lineId): ?CartItem
    {
        $cart = $this->cart();

        if ($cart === null) {
            return null;
        }

        return CartItem::query()->where('cart_id', $cart->getKey())->whereKey($lineId)->first();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function findItem(Cart $cart, int $variantId, array $options): ?CartItem
    {
        $wanted = $this->comparable($options);

        return CartItem::query()
            ->where('cart_id', $cart->getKey())
            ->where('product_variant_id', $variantId)
            ->get()
            ->first(fn (CartItem $item): bool => $this->comparable(is_array($item->options) ? $item->options : []) === $wanted);
    }

    /**
     * Options as they decide whether two lines are the same (the price at
     * the time of adding does not).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function comparable(array $options): array
    {
        unset($options['added_price']);
        $sort = function (array $values) use (&$sort): array {
            ksort($values);

            return array_map(fn (mixed $value): mixed => is_array($value) ? $sort($value) : $value, $values);
        };

        return $sort($options);
    }

    /**
     * Keeps the options the cart knows, with empty ones left out.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function cleanOptions(array $options): array
    {
        $clean = [];

        if (! empty($options['gift_wrap'])) {
            $clean['gift_wrap'] = true;
        }

        if (is_array($options['personalization'] ?? null) && filled($options['personalization']['text'] ?? null)) {
            $clean['personalization'] = array_filter([
                'text' => Str::limit(trim((string) $options['personalization']['text']), 28, ''),
                'style' => $options['personalization']['style'] ?? null,
            ], fn (mixed $value): bool => filled($value));
        }

        if (! empty($options['subscription'])) {
            $clean['subscription'] = (int) $options['subscription'];
        }

        if (is_array($options['gift_card'] ?? null) && (int) ($options['gift_card']['amount'] ?? 0) > 0) {
            $clean['gift_card'] = array_filter($options['gift_card'], fn (mixed $value): bool => filled($value));
            $clean['gift_card']['amount'] = (int) $options['gift_card']['amount'];
            /* CartItem::unit_price reads the chosen amount here. */
            $clean['amount'] = $clean['gift_card']['amount'];
        }

        if (is_array($options['box'] ?? null) && filled($options['box']['id'] ?? null)) {
            $clean['box'] = ['id' => (string) $options['box']['id'], 'type' => ($options['box']['type'] ?? 'kraft') === 'wooden' ? 'wooden' : 'kraft'];
        }

        if (isset($options['added_price'])) {
            $clean['added_price'] = (int) $options['added_price'];
        }

        return $clean;
    }

    /**
     * @throws CartException
     */
    private function assertPurchasable(ProductVariant $variant): void
    {
        $product = $variant->product;
        $status = self::value($product->status ?? 'active');
        $availability = $product->availability ?? 'available';

        if ($status !== null && $status !== 'active') {
            throw CartException::unavailable();
        }

        $purchasable = $availability instanceof BackedEnum && method_exists($availability, 'isPurchasable')
            ? $availability->isPurchasable()
            : in_array(self::value($availability), ['available', 'preorder', null], true);

        if (! $purchasable) {
            throw CartException::unavailable();
        }

        /* A ticket for an event that has begun is not sold. */
        if (self::value($product->type) === 'event_ticket' && $product->eventHasPassed()) {
            throw CartException::unavailable();
        }

        $limit = $this->stockLimit($variant);

        if ($limit !== null && $limit <= 0) {
            throw CartException::soldOut();
        }
    }

    /** What may be in the cart of this variant: its stock; null when not counted (pre-order, gift card). */
    private function stockLimit(ProductVariant $variant): ?int
    {
        $product = $variant->product;

        if ($product !== null && (self::value($product->type) === 'gift_card' || self::value($product->availability) === 'preorder')) {
            return null;
        }

        return $variant->stock === null ? null : max(0, (int) $variant->stock);
    }

    /**
     * The unit price of a line: the variant's, less the subscription
     * discount, plus the personal label (free for the tiers that include it);
     * a gift card costs the amount chosen.
     *
     * @param  array<string, mixed>  $options
     */
    private function unitPrice(ProductVariant $variant, array $options): int
    {
        if (self::value($variant->product?->type) === 'gift_card' && isset($options['gift_card']['amount'])) {
            return (int) $options['gift_card']['amount'];
        }

        $price = (int) $variant->price;

        if (! empty($options['subscription'])) {
            $price -= self::share($price, BigDecimal::of((string) config('shop.subscription.discount'))->dividedBy(100, 4)->jsonSerialize());
        }

        if (! empty($options['personalization']) && ! $this->labelIsFree()) {
            $price += (int) config('shop.label.price');
        }

        return $price;
    }

    private function labelIsFree(): bool
    {
        $account = $this->account();

        if ($account === null) {
            return false;
        }

        $benefits = (array) config('loyalty.tiers.'.self::value($account->tier).'.benefits', []);

        return in_array('Ücretsiz kişiye özel etiket', $benefits, true);
    }

    /**
     * The sets (“Kendi Setinizi Oluşturun”) whose every product is still in
     * the cart: config('shop.box_set.size') lines of one unit under one box
     * id. A set missing a product loses its discount until it is whole again.
     *
     * @param  Collection<int, CartItem>  $items
     * @return list<string>
     */
    private function completeSets(Collection $items): array
    {
        $size = max(1, (int) config('shop.box_set.size', 3));

        return $items
            ->groupBy(fn (CartItem $item): string => (string) (is_array($item->options) ? ($item->options['box']['id'] ?? '') : ''))
            ->reject(fn (Collection $group, string $box): bool => $box === '')
            ->filter(fn (Collection $group): bool => $group->count() === $size && $group->every(fn (CartItem $item): bool => (int) $item->quantity === 1))
            ->keys()
            ->map(fn (int|string $box): string => (string) $box)
            ->values()
            ->all();
    }

    private function toLine(CartItem $item, ProductVariant $variant, bool $inSet = false): CartLine
    {
        $product = $variant->product;
        $options = is_array($item->options) ? $item->options : [];
        $isGiftCard = self::value($product->type) === 'gift_card';
        $unit = $this->unitPrice($variant, $options);
        $subscription = ! empty($options['subscription']) ? (int) $options['subscription'] : null;
        $compare = $variant->compare_at_price !== null ? (int) $variant->compare_at_price : null;
        $onSale = ! $isGiftCard && $compare !== null && $compare > (int) $variant->price;

        if ($subscription !== null) {
            $compare = (int) $variant->price;
        }

        /* A whole set: the set discount (15 %) on the price, the old price struck through; codes do not stack on it. */
        $inSet = $inSet && ! $isGiftCard && $subscription === null;

        if ($inSet) {
            $compare = max($compare ?? 0, $unit);
            $unit -= self::share($unit, BigDecimal::of((int) config('shop.box_set.discount', 15))->dividedBy(100, 4)->jsonSerialize());
        }

        $images = method_exists($product, 'images') && $product->relationLoaded('images') ? $product->images : null;

        return new CartLine(
            id: (int) $item->getKey(),
            productId: (int) $product->getKey(),
            variantId: (int) $variant->getKey(),
            name: (string) $product->name,
            url: $this->productUrl($product),
            variantLabel: $this->variantLabel($variant, $options, $isGiftCard),
            quantity: (int) $item->quantity,
            unitPrice: $unit,
            compareAtPrice: $isGiftCard ? null : $compare,
            stock: $this->stockLimit($variant),
            addedPrice: isset($options['added_price']) ? (int) $options['added_price'] : null,
            onSale: $onSale,
            giftWrap: ! empty($options['gift_wrap']),
            isGiftCard: $isGiftCard,
            isPersonalized: ! empty($options['personalization']),
            subscriptionInterval: $subscription,
            shape: self::value($product->shape ?? null),
            tone: self::value($product->tone ?? null),
            image: $images?->first(),
            options: $options,
            product: $product,
            variant: $variant,
            inSet: $inSet,
            isTicket: self::value($product->type) === 'event_ticket',
        );
    }

    private function productUrl(Product $product): ?string
    {
        $url = $product->url ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * “Orta · 220 g”; with a subscription “· 2 ayda bir”, with a label “· Kişiye özel etiket”.
     *
     * @param  array<string, mixed>  $options
     */
    private function variantLabel(ProductVariant $variant, array $options, bool $isGiftCard): string
    {
        if ($isGiftCard) {
            return money((int) ($options['gift_card']['amount'] ?? $variant->price), false);
        }

        $size = match ($variant->size_code) {
            'small' => __('Küçük'),
            'medium' => __('Orta'),
            'large' => __('Büyük'),
            default => null,
        };

        $parts = array_values(array_filter([$size, $variant->name], fn (?string $part): bool => filled($part)));

        if ($parts === []) {
            $parts[] = (string) ($variant->product->kind_label ?? '');
        }

        if (! empty($options['subscription'])) {
            $months = (int) $options['subscription'];
            $parts[] = $months === 1 ? __('Ayda bir') : __(':count ayda bir', ['count' => $months]);
        }

        if (! empty($options['personalization'])) {
            $parts[] = __('Kişiye özel etiket');
        }

        if (is_array($options['box'] ?? null) && ($options['box']['type'] ?? null) === 'wooden') {
            $parts[] = __('Ahşap Kutu');
        }

        return implode(' · ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    private function normalizeCode(string $code): string
    {
        return Str::upper(trim($code));
    }

    /**
     * A code as the cart applies it: a coupon first, then a gift card. Every
     * refusal says why (the customer just typed it); for a stored code the
     * totals catch the refusal and drop the code from the figures.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array{code: string, type: 'percent'|'amount'|'free_shipping'|'gift_card', label: string, discount: int, rate: float, free_shipping: bool, gift_card: int, product_types: list<string>|null}
     *
     * @throws CartException
     */
    private function resolveCode(string $code, Collection $lines): array
    {
        $code = $this->normalizeCode($code);
        $coupon = Coupon::query()->where('code', $code)->first();

        if ($coupon !== null) {
            return $this->couponEffect($coupon, $lines);
        }

        if (class_exists(GiftCard::class)) {
            $bare = str_replace(['-', ' '], '', $code);
            $card = strlen($bare) === 12
                ? GiftCard::query()->where('code', implode('-', str_split($bare, 4)))->first()
                : null;

            if ($card !== null) {
                if (! (bool) $card->is_active) {
                    throw CartException::invalidCode();
                }

                if (self::isPast($card->expires_at)) {
                    throw CartException::expiredCode();
                }

                $balance = (int) $card->balance;

                if ($balance <= 0) {
                    throw CartException::usedUpCode();
                }

                return [
                    'code' => (string) $card->code,
                    'type' => 'gift_card',
                    'label' => __('Hediye kartı · :amount', ['amount' => money($balance)]),
                    'discount' => 0,
                    'rate' => 0.0,
                    'free_shipping' => false,
                    'gift_card' => $balance,
                    'product_types' => null,
                ];
            }
        }

        throw CartException::invalidCode();
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     * @return array{code: string, type: 'percent'|'amount'|'free_shipping', label: string, discount: int, rate: float, free_shipping: bool, gift_card: int, product_types: list<string>|null}
     *
     * @throws CartException
     */
    private function couponEffect(Coupon $coupon, Collection $lines): array
    {
        if (! (bool) ($coupon->is_active ?? true) || self::isFuture($coupon->starts_at)) {
            throw CartException::invalidCode();
        }

        if (self::isPast($coupon->expires_at)) {
            throw CartException::expiredCode();
        }

        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) {
            throw CartException::usedUpCode();
        }

        $user = $this->user();

        if ($coupon->user_id !== null) {
            if ($user === null) {
                throw CartException::signInForCode();
            }

            if ((string) $coupon->user_id !== (string) $user->getAuthIdentifier()) {
                throw CartException::invalidCode();
            }
        }

        if ($coupon->usesPerMember() !== null && $user !== null) {
            /* A use given back with its cancelled order does not count (as at checkout, PlaceOrder::redeemCoupon). */
            $used = CouponRedemption::query()->where('coupon_id', $coupon->getKey())->where('user_id', $user->getAuthIdentifier())->whereNull('reverted_at')->count();

            if ($used >= $coupon->usesPerMember()) {
                throw CartException::usedUpCode();
            }
        }

        // The minimum is measured on the product total, before discounts and shipping.
        $products = (int) $lines->filter(fn (CartLine $line): bool => ! $line->isGiftCard)->sum(fn (CartLine $line): int => $line->total());

        if ($coupon->min_basket !== null && $products < (int) $coupon->min_basket) {
            throw CartException::minimumBasket((int) $coupon->min_basket);
        }

        $type = (string) self::value($coupon->type);
        $types = is_array($coupon->product_types) && $coupon->product_types !== [] ? $coupon->product_types : null;
        $eligible = $lines->filter(fn (CartLine $line): bool => $line->isDiscountable()
            && ($types === null || in_array(self::value($line->product?->type), $types, true)));
        $eligibleTotal = (int) $eligible->sum(fn (CartLine $line): int => $line->total());
        $value = (int) $coupon->value;
        $cap = $coupon->max_discount !== null ? (int) $coupon->max_discount : null;
        $description = $coupon->description ?? null;

        if ($type !== 'free_shipping' && $eligibleTotal === 0) {
            throw new CartException(
                $types !== null && $lines->contains(fn (CartLine $line): bool => $line->isDiscountable())
                    ? __('Bu kod sepetinizdeki ürünlerde geçerli değil.')
                    : __('İndirimdeki ürünlerde kodlar ayrıca geçerli değildir.'),
                'coupon_code',
            );
        }

        $discount = match ($type) {
            'percent' => (int) $eligible->sum(fn (CartLine $line): int => self::share($line->total(), BigDecimal::of($value)->dividedBy(100, 4)->jsonSerialize())),
            'amount' => min($value, $eligibleTotal),
            default => 0,
        };
        $discount = $cap !== null ? min($discount, $cap) : $discount;

        [$rate, $label] = match ($type) {
            'percent' => [
                $cap !== null && $eligibleTotal > 0 ? round($discount / $eligibleTotal, 4) : $value / 100,
                __(':percent indirim', ['percent' => percent($value)]),
            ],
            'amount' => [
                $eligibleTotal > 0 ? round($discount / $eligibleTotal, 4) : 0.0,
                __(':amount indirim', ['amount' => money($value)]),
            ],
            default => [0.0, __('Ücretsiz kargo')],
        };

        return [
            'code' => Str::upper((string) $coupon->code),
            'type' => $type === 'free_shipping' ? 'free_shipping' : ($type === 'amount' ? 'amount' : 'percent'),
            /* A label, not a sentence: the coupon's description is written with its full stop (“Mum ve difüzörlerde geçerli.”). */
            'label' => filled($description) ? rtrim((string) $description, '.') : $label,
            'discount' => $discount,
            'rate' => (float) $rate,
            'free_shipping' => $type === 'free_shipping',
            'gift_card' => 0,
            'product_types' => $types === null ? null : array_values(array_map('strval', $types)),
        ];
    }

    /** A share of an amount in kuruş: $ratio as a decimal string (“0.15”), rounded half up unless told. */
    private static function share(int $amount, string $ratio, RoundingMode $mode = RoundingMode::HalfUp): int
    {
        return Money::ofMinor($amount, 'TRY')->multipliedBy($ratio, $mode)->getMinorAmount()->toInt();
    }

    private static function value(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    /** A date without a time (“son gün 28 Şubat”) lasts until the end of that day. */
    private static function isPast(mixed $date): bool
    {
        if ($date === null) {
            return false;
        }

        $moment = self::date($date);

        return ($moment->format('H:i:s') === '00:00:00' ? $moment->endOfDay() : $moment)->isPast();
    }

    private static function isFuture(mixed $date): bool
    {
        return $date !== null && self::date($date)->isFuture();
    }

    private static function date(mixed $date): Carbon
    {
        return $date instanceof DateTimeInterface ? Carbon::instance($date) : Carbon::parse((string) $date);
    }
}
