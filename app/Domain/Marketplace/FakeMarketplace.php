<?php

namespace App\Domain\Marketplace;

use App\Models\MarketplaceListing;
use RuntimeException;

/**
 * The marketplace that needs no contract (local development and tests;
 * never in production). It accepts every push; a listing whose SKU ends in
 * "-REFUSED" is refused, so the failure path can be tried.
 */
class FakeMarketplace implements MarketplaceGateway
{
    public function push(MarketplaceListing $listing, int $stock, int $price): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The fake marketplace is not available in production.');
        }

        if (str_ends_with($listing->external_sku, '-REFUSED')) {
            throw MarketplaceException::refused(__('Pazaryeri bu ürünü reddetti: barkod tanınmıyor.'));
        }
    }
}
