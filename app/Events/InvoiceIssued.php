<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The e-Arşiv invoice of an order is ready. E-mail: invoice-ready.
 */
class InvoiceIssued
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        /** The PDF on the local disk (invoices/ORD-….pdf) when the integrator sent one; attached to the e-mail. */
        public ?string $pdfPath = null,
    ) {}
}
