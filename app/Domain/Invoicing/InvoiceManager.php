<?php

namespace App\Domain\Invoicing;

/**
 * Picks the e-Arşiv integrator: config invoicing.driver. "fake" is for
 * local development and tests; "none" (and production until a contract
 * exists) leaves the invoice to be recorded by hand in the panel. A real
 * integrator is added to LIVE with its contract and credentials.
 */
class InvoiceManager
{
    /** @var array<string, class-string<InvoiceProvider>> */
    public const LIVE = [];

    public function connected(): bool
    {
        $driver = (string) config('invoicing.driver', 'none');

        return $driver === 'fake' ? ! app()->isProduction() : isset(self::LIVE[$driver]);
    }

    public function provider(): InvoiceProvider
    {
        if (! $this->connected()) {
            throw InvoiceException::notConnected();
        }

        $driver = (string) config('invoicing.driver');

        return app($driver === 'fake' ? FakeInvoiceProvider::class : self::LIVE[$driver]);
    }
}
