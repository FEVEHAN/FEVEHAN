<?php

namespace App\Domain\Marketplace;

/**
 * Picks the connection of a marketplace: config marketplace.driver. "fake"
 * serves every channel of marketplace.channels outside production; a real
 * connection is added to LIVE per marketplace once its contract and API
 * credentials exist (the channels without one are not connected).
 */
class MarketplaceManager
{
    /** @var array<string, class-string<MarketplaceGateway>> channel code => connection, for the live driver */
    public const LIVE = [];

    public function connected(string $channel): bool
    {
        return array_key_exists($channel, (array) config('marketplace.channels'))
            && ($this->driver() === 'fake' ? ! app()->isProduction() : isset(self::LIVE[$channel]));
    }

    public function gateway(string $channel): MarketplaceGateway
    {
        if (! $this->connected($channel)) {
            throw MarketplaceException::notConnected($channel);
        }

        return app($this->driver() === 'fake' ? FakeMarketplace::class : self::LIVE[$channel]);
    }

    public function driver(): string
    {
        return (string) config('marketplace.driver', 'fake');
    }
}
