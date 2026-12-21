<?php

namespace App\Domain\Invoicing;

use App\Models\Order;
use RuntimeException;

/**
 * The integrator that needs no contract (local development and tests;
 * never in production): a number from the year and the order, a link on
 * this site's own address space is not made (the customer downloads the
 * invoice from the account instead).
 */
class FakeInvoiceProvider implements InvoiceProvider
{
    public function issue(Order $order): IssuedInvoice
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The fake invoice provider is not available in production.');
        }

        return new IssuedInvoice('FAKE'.now()->format('Y').str_pad((string) $order->getKey(), 9, '0', STR_PAD_LEFT), null, now());
    }
}
