<?php

namespace App\Domain\Marketplace;

use App\Models\MarketplaceListing;

/**
 * A marketplace connection (Trendyol, Hepsiburada, n11, Amazon): tells the
 * marketplace the units and the price of one listing.
 */
interface MarketplaceGateway
{
    /**
     * @param  int  $stock  units the marketplace may sell
     * @param  int  $price  the sale price, kuruş
     *
     * @throws MarketplaceException when the marketplace refused or could not be reached
     */
    public function push(MarketplaceListing $listing, int $stock, int $price): void;
}
