<?php

/*
|--------------------------------------------------------------------------
| Carrier connections
|--------------------------------------------------------------------------
|
| Docs: docs/30-operations/30-payments-shipping.md. The driver is "fake"
| (local development and tests) until a carrier contract and its API
| credentials exist; a carrier whose connection is missing is typed by hand
| in the panel (tracking number), as before. App\Domain\Shipping.
|
*/

return [
    'driver' => env('CARRIER_DRIVER', 'fake'),

    /* How often the open parcels are asked about, in minutes. */
    'sync_every' => 30,
];
