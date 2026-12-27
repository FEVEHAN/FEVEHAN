<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Orders\OrderResource;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The documents the team prints (admin.html › Baskı ve PDF Şablonları): the
 * packing list (A5), the gift note card (A6), the gift receipt (A6) and the
 * return form (A4). Each is one self-contained page in black and white with
 * the system font and its own @page size; the e-invoice, the parcel label and
 * the order summary come from elsewhere (the invoice integrator, the carrier,
 * the shop's print style). Only panel staff reach them. They are in the
 * panel's language, except the gift receipt, which travels with the parcel
 * and is in the order's language.
 */
class PrintDocumentController extends Controller
{
    /** At most this many orders in one print (the bulk action's limit). */
    public const LIMIT = 100;

    public function packingList(Request $request): Response
    {
        abort_unless(OrderResource::allows('ship'), 403);

        $ids = collect(explode(',', (string) $request->query('orders')))
            ->map(fn (string $id): int => (int) $id)->filter()->unique()->take(self::LIMIT)->values();

        $orders = Order::query()->with('items')->whereKey($ids)->get()->sortBy(fn (Order $order): int => $ids->search($order->getKey()))->values();
        abort_if($orders->isEmpty(), 404);

        $shelves = ProductVariant::query()
            ->whereIn('id', $orders->flatMap(fn (Order $order) => $order->items->pluck('product_variant_id'))->unique())
            ->pluck('shelf', 'id');

        return $this->page('print.packing-list', ['orders' => $orders, 'shelves' => $shelves], 'A5');
    }

    public function giftNote(Order $order): Response
    {
        abort_unless(OrderResource::allows('ship'), 403);
        abort_unless(filled($order->gift_message), 404);

        return $this->page('print.gift-note', ['order' => $order], 'A6');
    }

    public function giftReceipt(Order $order): Response
    {
        abort_unless(OrderResource::allows('ship'), 403);

        $receipt = $order->giftReceiptRecord;
        abort_if($receipt === null, 404);

        $order->loadMissing('items');
        $lines = $order->items->filter(fn ($item): bool => collect((array) $receipt->items)->contains(fn ($row): bool => (int) ($row['order_item_id'] ?? 0) === $item->getKey()) || blank($receipt->items));

        /* The receipt goes into the parcel: it is in the order's language, whatever the panel speaks. */
        return Locales::in(
            Locales::isKnown((string) $order->locale) ? (string) $order->locale : Locales::DEFAULT,
            fn (): Response => $this->page('print.gift-receipt', ['receipt' => $receipt, 'lines' => $lines], 'A6'),
        );
    }

    public function returnForm(ReturnRequest $return): Response
    {
        abort_unless(OrderResource::allows('view'), 403);

        $return->loadMissing('items.orderItem', 'order');

        return $this->page('print.return-form', ['return' => $return], 'A4');
    }

    /** @param  array<string, mixed>  $data */
    private function page(string $view, array $data, string $size): Response
    {
        return response()->view($view, $data + ['size' => $size], 200, [
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:",
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
