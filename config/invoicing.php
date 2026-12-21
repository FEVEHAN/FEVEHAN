<?php

/*
|--------------------------------------------------------------------------
| e-Arşiv invoices
|--------------------------------------------------------------------------
|
| Docs: docs/30-operations/30-payments-shipping.md. "none": the team
| records the number the integrator issued (Fatura Kesildi). "fake": local
| development and tests. A real integrator is added to
| App\Domain\Invoicing\InvoiceManager::LIVE once its contract and API
| credentials exist.
|
*/

return [
    'driver' => env('INVOICE_DRIVER', 'none'),
];
