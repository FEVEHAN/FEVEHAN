<?php

namespace App\Http\Controllers\Account;

use App\Enums\Availability;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stock alerts (pages_account.stock_alerts): the products the customer
 * asked to hear about, each with its state (Stokta, Yakında, Bekleniyor),
 * what that means and the one action it allows; how alerts work. Another
 * customer's alert answers 404.
 */
class StockAlertController extends Controller
{
    public function index(Request $request): View
    {
        $alerts = $request->user()->stockAlerts()
            ->with(['product.variants', 'product.images', 'variant', 'alternative.variants'])
            ->latest()
            ->latest('id')
            ->get()
            ->filter(fn (StockAlert $alert): bool => $alert->product !== null)
            ->map(fn (StockAlert $alert): array => $this->row($alert))
            /* What can be bought now first, then what is coming, then what waits. */
            ->sortBy(fn (array $row): int => array_search($row['state'], ['in-stock', 'soon', 'waiting'], true))
            ->values();

        return view('pages.account.stock-alerts', ['alerts' => $alerts]);
    }

    /** "Bildirimi Kaldır": the row form (POST) or a DELETE from elsewhere. */
    public function destroy(Request $request, string $alert): RedirectResponse
    {
        $stockAlert = $request->user()->stockAlerts()->with('product')->whereKey((int) $alert)->firstOrFail();
        $name = (string) $stockAlert->product?->name;

        $stockAlert->delete();

        return redirect()->route('stock-alerts')->setStatusCode(303)
            ->with('status', __(':product için stok bildirimi kaldırıldı.', ['product' => $name]));
    }

    /**
     * One row of the list: the product as alerted (its size, else the
     * default), the badge and the note that explains it.
     *
     * @return array{alert: StockAlert, product: Product, size: ?string, sku: ?string, price: ?int, state: string, badge: string, variant: string, note: string, alternative: ?Product, purchasable: bool}
     */
    private function row(StockAlert $alert): array
    {
        $product = $alert->product;
        $variant = $alert->variant ?? $product->defaultVariant();
        $inStock = $product->is_purchasable && ($alert->variant === null ? ! $product->is_sold_out : ! $alert->variant->is_sold_out);
        $comingSoon = ! $inStock && in_array($product->availability, [Availability::Upcoming, Availability::Preorder], true);
        $size = $variant?->name;

        if ($inStock) {
            $state = 'in-stock';
            $note = $alert->notified_at !== null
                ? ($alert->variant !== null
                    ? __(':size boyutu yeniden stokta; bildiriminiz :date:suffix gönderildi.', ['size' => $size, 'date' => date_text($alert->notified_at, 'day'), 'suffix' => tr_suffix(date_text($alert->notified_at, 'day'))])
                    : __('Yeniden stokta; bildiriminiz :date:suffix gönderildi.', ['date' => date_text($alert->notified_at, 'day'), 'suffix' => tr_suffix(date_text($alert->notified_at, 'day'))]))
                : __('Yeniden stokta; bildiriminiz birazdan gönderilir.');
        } elseif ($comingSoon) {
            $state = 'soon';
            $note = $product->available_at !== null && $product->available_at->isFuture()
                ? __(':date:suffix satışta. Satış açıldığında ilk siz duyarsınız.', ['date' => date_text($product->available_at), 'suffix' => tr_suffix(date_text($product->available_at))])
                : __('Satış açıldığında ilk siz duyarsınız.');
        } else {
            $state = 'waiting';
            $note = (string) ($product->detail('restock') ?: __('Yeni üretimin tarihi kesinleşince yazarız.'));
        }

        $alternative = $state === 'waiting' && $alert->alternative?->is_purchasable ? $alert->alternative : null;

        return [
            'alert' => $alert,
            'product' => $product,
            'size' => $size,
            'sku' => $alert->variant?->sku,
            'price' => $variant?->price,
            'state' => $state,
            'badge' => match ($state) {
                'in-stock' => __('Stokta'),
                'soon' => __('Yakında'),
                default => __('Bekleniyor'),
            },
            'variant' => match ($state) {
                'in-stock' => 'success',
                'soon' => 'info',
                default => 'outline',
            },
            'note' => $note,
            'alternative' => $alternative,
            'purchasable' => $inStock,
        ];
    }
}
