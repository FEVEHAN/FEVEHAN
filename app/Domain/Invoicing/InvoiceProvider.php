<?php

namespace App\Domain\Invoicing;

use App\Models\Order;

/**
 * The e-Arşiv integrator (the licensed service that issues the invoice to
 * the tax authority): turns an order into an issued invoice. To whom it is
 * written: orders.billing_address (the company, its tax office and number,
 * e_invoice for an e-Fatura) and orders.national_id; without a number it
 * is config('shop.end_consumer_national_id').
 */
interface InvoiceProvider
{
    /** @throws InvoiceException when the integrator refuses or cannot be reached */
    public function issue(Order $order): IssuedInvoice;
}
