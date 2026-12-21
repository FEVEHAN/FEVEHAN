<?php

namespace App\Domain\Product;

use App\Events\StockAlertRegistered;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use App\Models\User;

/**
 * “Gelince Haber Ver” (docs/30-operations/40-automations.md › Tekrar
 * Stokta): one waiting alert per e-mail address and product (and size,
 * when one was chosen); asking again changes nothing. A new alert sends
 * the confirmation (StockAlertRegistered → stock-alert-registered); the
 * back-in-stock e-mail goes once, then the alert is closed.
 */
class StockAlerts
{
    /**
     * Returns the alert and whether it is new.
     *
     * @return array{0: StockAlert, 1: bool}
     */
    public function register(Product $product, ?ProductVariant $variant, string $email, ?User $user): array
    {
        $email = mb_strtolower(trim($email));
        $variant = $variant !== null && (int) $variant->product_id === (int) $product->getKey() ? $variant : null;

        $existing = StockAlert::query()
            ->waiting()
            ->where('email', $email)
            ->where('product_id', $product->getKey())
            ->where(fn ($query) => $variant === null
                ? $query->whereNull('product_variant_id')
                : $query->whereNull('product_variant_id')->orWhere('product_variant_id', $variant->getKey()))
            ->first();

        if ($existing !== null) {
            if ($user !== null && $existing->user_id === null) {
                $existing->forceFill(['user_id' => $user->getKey()])->save();
            }

            return [$existing, false];
        }

        $alert = StockAlert::query()->create([
            'email' => $email,
            'user_id' => $user?->getKey(),
            'product_id' => $product->getKey(),
            'product_variant_id' => $variant?->getKey(),
            'locale' => app()->getLocale(),
        ]);

        StockAlertRegistered::dispatch($alert);

        return [$alert, true];
    }
}
