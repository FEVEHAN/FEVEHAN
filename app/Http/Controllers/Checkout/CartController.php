<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Cart\CartException;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\HomeShowcase;
use App\Domain\Checkout\TypedFields;
use App\Domain\Product\RecentlyViewed;
use App\Domain\Product\WishlistService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\CartUpdateRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\View\Components\Support\FormMarkup;
use App\View\Storefront;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The cart page (pages_shop.py › cart_page, cart_empty; decisions 0110,
 * 0111). Everything works as a plain form: the quantities, “Kaldır” with
 * “Geri Al”, “Favorilere Taşı”, the gift note, the trial sizes, the code
 * box and the points switch post here and come back with 303 (PRG); the
 * page recounts itself while typing (js/fields.js, form[data-cart]).
 */
class CartController extends Controller
{
    /** Lines taken out, kept for “Geri Al” until the page is left: token => line. */
    public const REMOVED_KEY = 'cart.removed';

    public function __construct(private CartService $cart, private TypedFields $typedFields) {}

    public function show(Request $request, Storefront $storefront, HomeShowcase $showcase, RecentlyViewed $recent): View
    {
        /* Shown once: kept for the "Geri Al" that may follow, gone on the next visit. */
        $removed = array_filter((array) $request->session()->get(self::REMOVED_KEY, []), fn (mixed $line): bool => is_array($line) && empty($line['shown']));
        $request->session()->put(self::REMOVED_KEY, array_map(fn (array $line): array => ['shown' => true] + $line, $removed));

        if ($this->cart->isEmpty()) {
            return view('pages.checkout.cart-empty', [
                'families' => $storefront->families(),
                'categories' => $storefront->categories(),
                'bestSellers' => $showcase->bestSellers(),
                'recent' => $recent->products($request->user(), $request->hasSession() ? $request->session()->getId() : null),
                'removed' => $removed,
            ]);
        }

        return view('pages.checkout.cart', [
            'lines' => $this->cart->lines(),
            'totals' => $this->cart->totals(),
            'cartModel' => $this->cart->cart(),
            'removed' => $removed,
            'samples' => $this->samples(),
            'selectedSamples' => FormMarkup::sent('gift_message') ? (array) $request->old('samples') : $this->cart->samples(),
            'recommendations' => $this->cart->recommendations(4),
            'service' => $this->cart,
        ]);
    }

    /**
     * The cart form: the quantities and the gift block always; one of
     * remove, restore, move_to_wishlist when that button was pressed.
     */
    public function update(CartUpdateRequest $request, WishlistService $wishlist): RedirectResponse|JsonResponse
    {
        $status = $this->apply($request, $wishlist);

        if ($request->expectsJson()) {
            return response()->json(['status' => $status, 'count' => $this->cart->count(), 'total' => money($this->cart->totals()->total)]);
        }

        return redirect()->route('cart', [], 303)->with('status', $status ?? __('Sepetiniz güncellendi.'));
    }

    /**
     * Applies the cart form (also on “Ödemeye Geç”, before checkout opens).
     * Returns the sentence that says what happened, or null for a plain update.
     *
     * @throws ValidationException
     */
    public function apply(CartUpdateRequest $request, WishlistService $wishlist): ?string
    {
        $status = null;

        foreach ((array) $request->validated('items', []) as $lineId => $item) {
            $quantity = (int) ($item['quantity'] ?? 0);
            $line = $this->cart->line((int) $lineId);

            if ($line === null) {
                continue;
            }

            if ($quantity <= 0) {
                $this->cart->remove($line->id);

                continue;
            }

            if ($quantity !== $line->quantity) {
                $updated = $this->cart->update($line->id, $quantity);

                if ($updated !== null && $updated->quantity < $quantity) {
                    $status = __('Stokta son :count adet kaldı; daha fazla eklenemiyor.', ['count' => $updated->quantity]);
                }
            }
        }

        if ($request->has('gift_message') || $request->has('is_gift') || $request->has('gift_receipt')) {
            $this->cart->setGift($request->boolean('is_gift'), $request->validated('gift_message'), $request->boolean('gift_receipt'));
        }

        if ($request->has('samples') || $request->has('update') || $request->has('checkout')) {
            $this->cart->setSamples((array) $request->validated('samples', []));
        }

        if ($request->has('use_points') || $request->has('update')) {
            try {
                $this->cart->usePoints($request->boolean('use_points'));
            } catch (CartException $exception) {
                throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
            }
        }

        if (filled($request->validated('remove'))) {
            $line = $this->cart->remove((int) $request->validated('remove'));

            if ($line !== null) {
                $this->rememberRemoved($request, $line);
                $status = __(':name sepetten çıkarıldı.', ['name' => $line->name]);
            }
        }

        if (filled($request->validated('restore'))) {
            $status = $this->restore($request, (string) $request->validated('restore')) ?? $status;
        }

        if (filled($request->validated('move_to_wishlist'))) {
            $line = $this->cart->line((int) $request->validated('move_to_wishlist'));

            if ($line !== null && $line->product instanceof Product) {
                $wishlist->add($line->product, $line->variant, $request->user());
                $this->cart->remove($line->id);
                $status = __(':name favorilerinize taşındı.', ['name' => $line->name]);
            }
        }

        return $status;
    }

    /** The code box: a coupon or a gift card code; remove_coupon takes one off. */
    public function discount(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->filled('remove_coupon')) {
            return $this->removeDiscount($request);
        }

        /* Applied or refused, the page comes back with what was typed in it. */
        $request->merge($this->typedFields->read($request));

        $data = $request->validate(
            ['coupon_code' => ['required', 'string', 'max:40']],
            ['coupon_code.*' => __('İndirim kodunu ya da hediye kartı kodunu yazın.')],
        );

        try {
            $label = $this->cart->applyCode($data['coupon_code']);
        } catch (CartException $exception) {
            throw ValidationException::withMessages(['coupon_code' => $exception->getMessage()]);
        }

        $status = __('Kod uygulandı: :effect.', ['effect' => rtrim($label, '.')]);

        if ($request->expectsJson()) {
            return response()->json(['status' => $status, 'total' => money($this->cart->totals()->total)]);
        }

        return $this->returnTyped($request)->with('status', $status);
    }

    public function removeDiscount(Request $request): RedirectResponse|JsonResponse
    {
        $code = $request->string('remove_coupon')->trim()->toString();
        $this->cart->removeCode($code !== '' ? $code : null);
        $status = __('Kod kaldırıldı.');

        if ($request->expectsJson()) {
            return response()->json(['status' => $status, 'total' => money($this->cart->totals()->total)]);
        }

        return $this->returnTyped($request)->with('status', $status);
    }

    /** “Bu siparişte kullan” on its own (the switch posts the cart form; this is its no-JavaScript address). */
    public function points(Request $request): RedirectResponse
    {
        try {
            $this->cart->usePoints($request->boolean('use_points'));
        } catch (CartException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }

        return redirect()->to($this->back($request), 303)->with('status', $request->boolean('use_points') ? __('Puanlarınız bu siparişte kullanılacak.') : __('Puan kullanımı kaldırıldı.'));
    }

    public function gift(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['gift_message' => ['nullable', 'string', 'max:'.(int) config('shop.gift_wrap.note_chars', 200)]],
            ['gift_message.*' => __('Not en fazla :max karakter olabilir.', ['max' => (int) config('shop.gift_wrap.note_chars', 200)])],
        );

        $this->cart->setGift($request->boolean('is_gift'), $data['gift_message'] ?? null, $request->boolean('gift_receipt'));

        return redirect()->route('cart', [], 303)->with('status', __('Hediye notunuz kaydedildi.'));
    }

    /** The drawer's no-JavaScript address: the cart page. */
    public function drawer(): RedirectResponse
    {
        return redirect()->route('cart', [], 303);
    }

    private function rememberRemoved(Request $request, CartLine $line): void
    {
        $removed = (array) $request->session()->get(self::REMOVED_KEY, []);
        $removed[Str::random(12)] = ['variant' => $line->variantId, 'quantity' => $line->quantity, 'options' => $line->options, 'name' => $line->name];
        $request->session()->put(self::REMOVED_KEY, array_slice($removed, -5, null, true));
    }

    private function restore(Request $request, string $token): ?string
    {
        $removed = (array) $request->session()->get(self::REMOVED_KEY, []);
        $line = $removed[$token] ?? null;

        if (! is_array($line) || ! ProductVariant::query()->whereKey((int) $line['variant'])->exists()) {
            return null;
        }

        unset($removed[$token]);
        $request->session()->put(self::REMOVED_KEY, $removed);

        try {
            $this->cart->add((int) $line['variant'], (int) $line['quantity'], (array) $line['options']);
        } catch (CartException $exception) {
            throw ValidationException::withMessages(['restore' => $exception->getMessage()]);
        }

        return __(':name sepetinize geri eklendi.', ['name' => (string) $line['name']]);
    }

    /** The free trial sizes offered under the cart: published candles with a sample size. */
    private function samples(): Collection
    {
        return Product::query()
            ->published()
            ->withCardData()
            ->where('type', 'candle')
            ->orderByDesc('sales_90d')
            ->limit(4)
            ->get();
    }

    /** Back to the page the code box is on, with what was typed in its form. */
    private function returnTyped(Request $request): RedirectResponse
    {
        $typed = $this->typedFields->read($request);
        $response = redirect()->to($this->back($request), 303);

        return $typed === [] ? $response : $response->withInput($typed);
    }

    /** Back to the page the box sits on: the cart or the checkout. */
    private function back(Request $request): string
    {
        $previous = url()->previous();

        return str_starts_with($previous, route('checkout')) ? route('checkout') : route('cart');
    }
}
