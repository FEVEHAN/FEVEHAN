<?php

namespace App\Domain\Product;

use App\Enums\BillingType;
use App\Models\Address;
use App\Models\Product;
use App\Models\User;

/**
 * The corporate price list of a product page (?view=b2b; decision 0115,
 * config shop.corporate_tiers): by quantity, VAT excluded, the retail
 * price (VAT included) less the tier's discount. The buy box draws it
 * (x-buy-box :corporate) with the company the invoice goes to.
 */
class CorporatePricing
{
    /** The most a corporate order takes from the product page; more is a quote. */
    public const MAX_QUANTITY = 500;

    /**
     * @return array{company: string|null, min: int, max: int, retail: int, tiers: list<array{min: int, max: int|null, discount: int, unit: int}>}
     */
    public function for(Product $product, ?User $user): array
    {
        $retail = (int) $product->price;
        $vat = (int) config('shop.vat_rate', 20);
        $net = $retail * 100 / (100 + $vat);

        $tiers = collect((array) config('shop.corporate_tiers'))
            ->map(fn (array $tier): array => [
                'min' => (int) $tier['min'],
                'max' => isset($tier['max']) ? (int) $tier['max'] : null,
                'discount' => (int) $tier['discount'],
                'unit' => (int) round($net * (100 - (int) $tier['discount']) / 100),
            ])
            ->sortBy('min')
            ->values()
            ->all();

        return [
            'company' => $this->company($user),
            'min' => (int) ($tiers[0]['min'] ?? 1),
            'max' => self::MAX_QUANTITY,
            'retail' => $retail,
            'tiers' => $tiers,
        ];
    }

    /** The company on the customer's corporate billing address, the billing default first. */
    private function company(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $company = Address::query()
            ->where('user_id', $user->getKey())
            ->where('billing_type', BillingType::Corporate)
            ->whereNotNull('company')
            ->orderByDesc('is_billing_default')
            ->orderByDesc('is_default')
            ->value('company');

        return filled($company) ? (string) $company : null;
    }
}
