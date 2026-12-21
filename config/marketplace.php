<?php

/*
|--------------------------------------------------------------------------
| Marketplace connections
|--------------------------------------------------------------------------
|
| Docs: docs/30-operations/30-payments-shipping.md › Pazaryerleri. The shop's
| stock and price are pushed out to the marketplaces (App\Domain\Marketplace).
| The driver is "fake" (local development and tests: it accepts every push
| and keeps none) until a marketplace contract and its API credentials
| exist; a channel without a live connection shows "Bağlı Değil" in the
| panel and nothing is pushed to it.
|
*/

return [
    'driver' => env('MARKETPLACE_DRIVER', 'fake'),

    /* The marketplaces a listing can be on: code => name. */
    'channels' => [
        'trendyol' => 'Trendyol',
        'hepsiburada' => 'Hepsiburada',
        'n11' => 'n11',
        'amazon' => 'Amazon Türkiye',
    ],

    /* Units a push may not exceed: a marketplace is never told more than this. */
    'max_stock' => 999,
];
