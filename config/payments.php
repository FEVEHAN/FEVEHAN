<?php

/*
|--------------------------------------------------------------------------
| Card payments, instalments and the carriers of the checkout
|--------------------------------------------------------------------------
|
| Docs: docs/30-operations/30-payments-shipping.md, docs/20-architecture/
| 50-security.md. The providers' keys live in config/shop.php › payment
| (from the environment only). The card data never reaches this server:
| the provider's hosted form or script takes it (App\Domain\Payments).
| Amounts are kuruş.
|
*/

return [

    /*
     * The card gateway: fake, iyzico or paytr. Left empty, the provider named
     * in shop.payment.card_provider is used once its keys are set, and the
     * fake gateway otherwise (local development and tests; never in
     * production, where it refuses to start).
     */
    'driver' => env('PAYMENT_DRIVER'),

    /* The fake gateway's test answers: a payment_token of "fail" is refused with this code. */
    'fake' => [
        'decline_code' => '05',
        /* The test bank's 3D Secure page (approve / refuse) before the answer; local only. */
        'bank_page' => (bool) env('PAYMENT_FAKE_BANK', false),
        /* Set to a message, every refund is refused with it (tests); empty: refunds go through. */
        'refund_error' => env('PAYMENT_FAKE_REFUND_ERROR'),
    ],

    /*
     * Instalment plans: count => interest (percent of the amount, a decimal
     * string). 2 and 3 instalments cost the single payment's price. A plan is
     * offered only when every instalment is at least min_instalment.
     */
    'installments' => [
        1 => '0',
        2 => '0',
        3 => '0',
        6 => '6',
        9 => '9.3',
    ],
    'min_instalment' => 10000,

    /* How long a payment link (order-pay) stays valid: the end of the day this many days on. */
    'link_days' => 1,

    /* The provider's 3D Secure page must answer within this many seconds. */
    'timeout' => 20,

    /*
     * Carriers (pages_checkout.py › shipping_section): transit days after
     * the parcel leaves (from–to, business days), whether the carrier
     * delivers on Saturday and the surcharge of a next-day service (on top
     * of the shipping fee, even when shipping is free).
     */
    'carriers' => [
        'yurtici' => ['days' => [1, 2], 'saturday' => true, 'surcharge' => 0],
        'aras' => ['days' => [1, 2], 'saturday' => false, 'surcharge' => 0],
        'mng' => ['days' => [1, 1], 'saturday' => false, 'surcharge' => 4990],
    ],

    /*
     * The wallet buttons of Hızlı Ödeme: "express" are the ordinary ones
     * (a card payment at the provider's page); "device" are Apple Pay and
     * Google Pay, shown only on a device that can pay with them. List a
     * device wallet only once the provider has it switched on for the shop
     * (for Apple Pay also the merchant domain verification file under
     * /.well-known/).
     */
    'wallets' => [
        'express' => ['masterpass', 'bkm', 'iyzico'],
        'device' => [],
    ],

    /*
     * Delivery time by province: extra transit days added to the carriers'
     * own days, as extra days => province codes (the plate code, cities.id).
     * The default puts the far east and south-east at one day more; the
     * figures follow the carrier agreement once it is signed.
     */
    'regions' => [
        'extra_days' => [
            1 => [2, 4, 12, 13, 21, 23, 24, 25, 27, 30, 36, 44, 47, 49, 56, 62, 63, 65, 69, 72, 73, 75, 76, 79],
        ],
    ],

    /*
     * Pick-up points (parcel lockers and branches): code => label. They come
     * from the carrier's point list; while the list is empty, "Teslimat
     * Noktası" is not offered. hold_days: how long a parcel waits there.
     */
    'pickup' => [
        'carrier' => 'yurtici',
        'hold_days' => 7,
        'points' => [],
    ],

    /* The gift's delivery day: how many days the picker lists, then "Başka Gün" up to the end of the next month. */
    'delivery_days' => 5,
];
