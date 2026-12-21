<?php

namespace App\Domain\Shipping;

/**
 * Picks the connection of a carrier: config shipping.driver. "fake" serves
 * every carrier of shop.carriers; a real connection is added here per
 * carrier once its contract and API credentials exist (the carrier names
 * without one are not connected).
 */
class CarrierManager
{
    /** @var array<string, class-string<CarrierGateway>> carrier code => connection, for the live driver */
    public const LIVE = [];

    public function connected(string $carrier): bool
    {
        return array_key_exists($carrier, (array) config('shop.carriers'))
            && ($this->driver() === 'fake' ? ! app()->isProduction() : isset(self::LIVE[$carrier]));
    }

    public function gateway(string $carrier): CarrierGateway
    {
        if (! array_key_exists($carrier, (array) config('shop.carriers'))) {
            throw CarrierException::unknown($carrier);
        }

        if (! $this->connected($carrier)) {
            throw CarrierException::notConnected($carrier);
        }

        return app($this->driver() === 'fake' ? FakeCarrier::class : self::LIVE[$carrier]);
    }

    public function driver(): string
    {
        return (string) config('shipping.driver', 'fake');
    }
}
