<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Analytics\Ga4;
use App\Domain\Product\ProductState;
use App\Domain\Product\StockAlerts;
use App\Http\Requests\Shop\StockAlertRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * “Gelince Haber Ver” (route stock-alert.store): the buy box's form of a
 * sold out or coming product and the shell's dialog from any list. One
 * waiting alert per e-mail address and product; asking again keeps the
 * one there is (StockAlerts). A new alert sends its confirmation
 * (StockAlertRegistered).
 *
 * Both forms post normally (data-submit-once): 303 to the product page,
 * which says what will happen. A script that asks for JSON gets the
 * message and whether the alert is new.
 */
class StockAlertController
{
    public function store(StockAlertRequest $request, StockAlerts $alerts): JsonResponse|RedirectResponse
    {
        $product = $request->product()->loadMissing('variants');
        $variant = $request->variant();
        $user = $request->user() instanceof User ? $request->user() : null;

        [, $created] = $alerts->register($product, $variant, (string) $request->validated('email'), $user);

        $message = $this->message($product, $variant, $created);

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'created' => $created], $created ? 201 : 200);
        }

        if ($created) {
            Ga4::flash('stock_alert_signup', ['items' => [Ga4::item($product)]]);
        }

        return redirect()->to($product->url, 303)->with('status', $message);
    }

    private function message(Product $product, ?ProductVariant $variant, bool $created): string
    {
        $kind = app()->getLocale() === 'tr' ? tr_lower((string) $product->kind_label) : mb_strtolower((string) $product->kind_label);
        $size = $variant?->name ?? $product->size_label;
        $name = filled($size)
            ? __(':name (:kind, :size)', ['name' => $product->name, 'kind' => $kind, 'size' => $size])
            : (string) $product->name;

        if (! $created) {
            return __(':product için bildiriminiz zaten kayıtlı; tek bir e-posta göndereceğiz.', ['product' => $name]);
        }

        return ProductState::of($product) === ProductState::Upcoming
            ? __(':product satışa çıktığında size tek bir e-posta göndereceğiz.', ['product' => $name])
            : __(':product stoka girdiğinde size tek bir e-posta göndereceğiz.', ['product' => $name]);
    }
}
