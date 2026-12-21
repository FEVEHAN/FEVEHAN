<?php

namespace App\Domain\Invoicing;

use App\Models\Order;

/**
 * The e-Arşiv integrator (the licensed service that issues the invoice to
 * the tax authority): turns an order into an issued invoice.
 */
interface InvoiceProvider
{
    /** @throws InvoiceException when the integrator refuses or cannot be reached */
    public function issue(Order $order): IssuedInvoice;
}
