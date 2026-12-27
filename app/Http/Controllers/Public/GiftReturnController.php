<?php

namespace App\Http\Controllers\Public;

use App\Domain\Returns\ReturnRequestService;
use App\Domain\Returns\ReturnWindow;
use App\Http\Requests\Public\GiftReturnRequest;
use App\Models\GiftReceipt;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The gift's recipient changes or returns it from the gift receipt
 * (“Değiştir”, “Bakiyeye Çevir”): no account, the buyer is never told, no
 * price shown. The signed receipt page opens the way (the receipt is kept
 * in the session); the return's e-mails and the gift card balance go to
 * the e-mail the recipient writes here.
 */
class GiftReturnController
{
    /** The session key the receipt page sets (GiftLinkController::giftReceipt). */
    public const SESSION_KEY = 'gift_receipt';

    public function create(Request $request): View|RedirectResponse
    {
        $done = $request->session()->get('gift_return');

        if (is_int($done) && ($return = ReturnRequest::query()->with('giftReceipt')->find($done)) !== null) {
            return view('pages.public.gift-return', ['receipt' => $return->giftReceipt, 'done' => $return, 'lines' => collect(), 'mode' => null]);
        }

        $receipt = $this->receipt($request);

        if ($receipt === null || ! $receipt->isValid()) {
            return redirect()->route('home');
        }

        $mode = $request->query('mode') === 'credit' ? 'credit' : 'exchange';

        return view('pages.public.gift-return', [
            'receipt' => $receipt,
            'done' => null,
            'lines' => $this->lines($receipt, $mode === 'exchange'),
            'mode' => $mode,
        ]);
    }

    public function store(GiftReturnRequest $request, ReturnRequestService $returns): RedirectResponse
    {
        $receipt = $this->receipt($request);

        abort_if($receipt === null, 403);

        $order = $receipt->order;
        $exchange = $request->exchange();
        $this->checkExchange($order->items()->get()->keyBy('id'), $exchange);

        $return = $returns->create(
            $order,
            $request->quantities(),
            $request->reasons(),
            'drop_off',
            'store_credit',
            [],
            ['receipt' => $receipt, 'name' => (string) $request->validated('name'), 'email' => (string) $request->validated('email'), 'exchange' => $exchange],
        );

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('gift-return')->setStatusCode(303)->with('gift_return', (int) $return->getKey());
    }

    private function receipt(Request $request): ?GiftReceipt
    {
        $id = $request->session()->get(self::SESSION_KEY);

        return is_int($id) ? GiftReceipt::query()->with('order.items.product')->find($id) : null;
    }

    /**
     * The receipt's lines that can go back, with the units and, for an
     * exchange, the sizes and scents at the same price that are in stock.
     *
     * @return Collection<int, array{item: OrderItem, units: int, options: array<int, string>}>
     */
    private function lines(GiftReceipt $receipt, bool $withOptions): Collection
    {
        $order = $receipt->order;
        $window = new ReturnWindow($order);
        $items = $order->items->keyBy('id');

        return collect((array) $receipt->items)
            ->map(function (array $line) use ($items, $window, $withOptions): ?array {
                $item = $items->get((int) ($line['order_item_id'] ?? 0));

                if (! $item instanceof OrderItem) {
                    return null;
                }

                /* A room spray comes back only with the buyer's own statement that it is unopened (the account's return form). */
                $units = $window->needsUnopenedDeclaration($item) ? 0 : min((int) ($line['quantity'] ?? 0), $window->returnableQuantity($item));

                return $units > 0 ? [
                    'item' => $item,
                    'units' => $units,
                    'options' => $withOptions ? $this->sameValue($item) : [],
                ] : null;
            })
            ->filter()
            ->values();
    }

    /** @return array<int, string> variant id => "Amber ve Sedir · 220 g" */
    private function sameValue(OrderItem $item): array
    {
        return ProductVariant::query()
            ->with('product')
            ->where('price', $item->unit_price)
            ->inStock()
            ->whereKeyNot($item->product_variant_id)
            ->whereHas('product', fn (Builder $product) => $product->visible())
            ->limit(60)
            ->get()
            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->getKey() => $variant->product->name.' · '.$variant->name])
            ->sort()
            ->all();
    }

    /**
     * Each wanted variant is in stock and at the same price as the line it
     * replaces (the recipient never pays or gets the difference).
     *
     * @param  Collection<int, OrderItem>  $items
     * @param  array<int, int>  $exchange
     */
    private function checkExchange(Collection $items, array $exchange): void
    {
        foreach ($exchange as $itemId => $variantId) {
            $item = $items->get($itemId);
            $variant = ProductVariant::query()->find($variantId);

            if ($item === null || $variant === null || (int) $variant->price !== (int) $item->unit_price || $variant->is_sold_out) {
                throw ValidationException::withMessages([
                    'exchange.'.$itemId => __('Bu seçenek artık yok; listeden başka bir koku ya da boy seçin.'),
                ]);
            }
        }
    }
}
