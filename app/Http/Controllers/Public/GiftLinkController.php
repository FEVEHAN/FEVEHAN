<?php

namespace App\Http\Controllers\Public;

use App\Domain\Catalog\FilterPath;
use App\Domain\Orders\OrderAccess;
use App\Enums\ProductType;
use App\Models\GiftCard;
use App\Models\GiftReceipt;
use App\Models\OrderItem;
use App\Models\Product;
use App\View\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The recipient's pages, opened from a signed link in an e-mail or on the
 * printed receipt; no account needed, never indexed or cached (the routes
 * are private). t is the record's token: GiftCard::viewUrl() and
 * GiftReceipt::viewUrl() make the links. A link that was not signed here
 * is refused (403); a signed link whose record is gone is 404.
 */
class GiftLinkController
{
    /** Cards under “Kartınıza Sığan Kokular”. */
    public const PICKS = 4;

    /**
     * The gift card (pages_promo.py › gift_card_view): the card and the
     * sender's note first, the code under them, how to use it, then the
     * best-loved products what is left on it covers. A card that is closed,
     * ran out or was spent says so instead, without its code.
     */
    public function giftCard(Request $request, Storefront $storefront): View
    {
        $this->ensureSigned($request);

        $card = GiftCard::query()->where('token', (string) $request->query('t'))->firstOrFail();

        OrderAccess::keepSignedAcrossLanguages($request, 'gift-card-view', ['t' => $card->token]);

        if (! $card->isUsable()) {
            return view('pages.public.gift-card-closed', ['card' => $card]);
        }

        $spend = (int) $card->balance;
        $category = $storefront->categories()->first();

        return view('pages.public.gift-card-view', [
            'card' => $card,
            'amount' => (int) $card->initial_amount,
            'spend' => $spend,
            'picks' => $this->picksWithin($spend),
            'giftCardUrl' => $storefront->giftCard()?->url,
            'allUrl' => $category ? FilterPath::url($category, ['max' => intdiv($spend, 100)]) : route('home'),
        ]);
    }

    /**
     * The gift receipt (pages_promo.py › gift_receipt): what was sent,
     * without prices; an exchange or a return goes to the recipient (as
     * balance), the sender is never told.
     */
    public function giftReceipt(Request $request): View
    {
        $this->ensureSigned($request);

        $receipt = GiftReceipt::query()
            ->with('order')
            ->where('token', (string) $request->query('t'))
            ->firstOrFail();

        OrderAccess::keepSignedAcrossLanguages($request, 'gift-receipt', ['t' => $receipt->token]);

        /* The way to change or return it (GiftReturnController) opens from this signed page only. */
        $request->session()->put(GiftReturnController::SESSION_KEY, (int) $receipt->getKey());

        return view('pages.public.gift-receipt', [
            'receipt' => $receipt,
            'lines' => $this->receiptLines($receipt),
        ]);
    }

    private function ensureSigned(Request $request): void
    {
        abort_unless(filled($request->query('t')) && $request->hasValidSignature(), 403);
    }

    /**
     * The best-loved products a card of this amount pays for whole: on
     * sale, in stock, the gift card itself left out.
     *
     * @return Collection<int, Product>
     */
    private function picksWithin(int $amount): Collection
    {
        return Product::query()
            ->visible()
            ->withCardData()
            ->where('type', '!=', ProductType::GiftCard)
            ->orderByDesc('sales_90d')
            ->orderByDesc('rating_count')
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $product): bool => $product->is_purchasable && $product->price !== null && $product->price <= $amount)
            ->take(self::PICKS)
            ->values();
    }

    /**
     * The receipt's lines: name and size as sold (the order line, in the
     * page's language), the product for its picture and kind; no price.
     *
     * @return Collection<int, array{name: string, meta: string, quantity: int, product: ?Product}>
     */
    private function receiptLines(GiftReceipt $receipt): Collection
    {
        $items = collect($receipt->items ?? []);
        $orderItems = OrderItem::query()
            ->with('product')
            ->whereIn('id', $items->pluck('order_item_id')->filter())
            ->get()
            ->keyBy('id');

        return $items->map(function (array $item) use ($orderItems): array {
            $line = $orderItems->get($item['order_item_id'] ?? null);
            $product = $line?->product;
            $name = $line?->name ?? $this->localized($item['name'] ?? '');
            $variant = $line?->variant_name ?? $this->localized($item['variant_name'] ?? '');
            $quantity = (int) ($item['quantity'] ?? $line?->quantity ?? 1);

            return [
                'name' => (string) $name,
                'meta' => collect([$product?->kind_label, $variant])->filter()->implode(' · '),
                'quantity' => $quantity,
                'product' => $product,
            ];
        })->values();
    }

    /** A snapshot value kept in both languages ({"tr": …, "en": …}). */
    private function localized(mixed $value): string
    {
        return is_array($value) ? (string) ($value[app()->getLocale()] ?? reset($value) ?: '') : (string) $value;
    }
}
