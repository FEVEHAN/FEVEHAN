<?php

/*
|--------------------------------------------------------------------------
| Shop settings: the one source of every number the pages say
|--------------------------------------------------------------------------
|
| Design system: design-system/src/data.py (FREE_SHIPPING, SHIPPING_FEE,
| TRANSFER_RATE, ...). Docs: docs/30-operations/30-payments-shipping.md.
| Amounts are integers in kuruş (1 TL = 100), never floats. Page copy reads
| the number from here; it is never typed into a view.
|
*/

return [

    'brand' => 'FEVEHAN',

    /*
     * The logo (decision 0123): null until the brand has one. When it arrives:
     * ['src' => '/assets/brand/logo.svg', 'inverse' => '/assets/brand/logo-inverse.svg',
     *  'width' => 120, 'height' => 32, 'email' => '/assets/brand/logo-email.png',
     *  'email_inverse' => '/assets/brand/logo-email-inverse.png'].
     * <x-brand-mark> draws it wherever the name stands today.
     */
    'logo' => null,

    /* Canonical site address (Open Graph, e-mails, feeds, llms.txt). */
    'url' => 'https://fevehan.com',

    /* The design system folder: the styleguide at /design/ reads it (never in production). */
    'design_system' => env('DESIGN_SYSTEM_PATH', base_path('../design-system')),

    'currency' => 'TRY',

    /*
     * The languages the shop starts with (docs/20-architecture/40-urls-and-i18n.md › Diller).
     * Turkish is the source language and is always on; the panel (Ayarlar › Diller)
     * turns the others on and off and adds new ones over this list.
     *
     * German, Dutch and French come translated (lang/<code>.json, lang/<code>/paths.php,
     * database/data/languages/<code>) and start switched off: the shop turns each on in
     * the panel once its content is in (Ayarlar › Diller › Hazır Çevirileri Yükle).
     */
    'languages' => [
        'tr' => ['name' => 'Türkçe', 'region' => 'Türkiye', 'active' => true],
        'en' => ['name' => 'English', 'region' => 'International', 'active' => true],
        'de' => ['name' => 'Deutsch', 'region' => 'Deutschland', 'active' => false],
        'nl' => ['name' => 'Nederlands', 'region' => 'Nederland', 'active' => false],
        'fr' => ['name' => 'Français', 'region' => 'France', 'active' => false],
    ],

    /*
     * The languages the panel's own interface is written in. Every other language is
     * managed in the panel (Ayarlar › Diller, Ayarlar › Çeviriler, the language tabs of
     * a record) and read by customers; the staff keep reading the panel in one of these.
     */
    'panel_languages' => ['tr', 'en'],

    /* Shipping. */
    'free_shipping' => 150000,
    'shipping_fee' => 7990,
    'carriers' => ['aras' => 'Aras Kargo', 'yurtici' => 'Yurtiçi Kargo', 'mng' => 'MNG Kargo'],
    /* The carriers' own tracking sites (the order page's "Kargo Firmasında İzle"). */
    'carrier_urls' => [
        'aras' => 'https://www.araskargo.com.tr',
        'yurtici' => 'https://www.yurticikargo.com',
        'mng' => 'https://www.mngkargo.com.tr',
    ],
    'cutoff_hour' => '14:00',
    /* The courier collects the day's parcels at this hour: the cancel page gives it as the last moment. */
    'pickup_hour' => '16:00',
    /* Provinces (plate codes) no carrier goes to now: closed in the address form, refused at checkout (Ayarlar › Kargo ve Ödeme). */
    'closed_cities' => [],

    /* Payment. */
    'transfer_rate' => 3,
    'transfer_days' => 3,
    'cod_fee' => 2990,
    'cod_limit' => 500000,
    'vat_rate' => 20,
    /* e-Arşiv: the end-consumer number when no national id is given. */
    'end_consumer_national_id' => '11111111111',

    'banks' => [
        ['name' => 'Örnek Bank', 'holder' => 'FEVEHAN AŞ', 'iban' => 'TR00 0000 0000 0000 0000 0000 00'],
        ['name' => 'Deneme Bankası', 'holder' => 'FEVEHAN AŞ', 'iban' => 'TR11 1111 1111 1111 1111 1111 11'],
    ],

    /* Payment providers (adapters: App\Domain\Payments). Keys come from the environment only. */
    'payment' => [
        'card_provider' => env('PAYMENT_CARD_PROVIDER', 'iyzico'),
        'iyzico' => [
            'api_key' => env('IYZICO_API_KEY'),
            'secret_key' => env('IYZICO_SECRET_KEY'),
            'base_url' => env('IYZICO_BASE_URL', 'https://sandbox-api.iyzipay.com'),
        ],
        'paytr' => [
            'merchant_id' => env('PAYTR_MERCHANT_ID'),
            'merchant_key' => env('PAYTR_MERCHANT_KEY'),
            'merchant_salt' => env('PAYTR_MERCHANT_SALT'),
            'test_mode' => (bool) env('PAYTR_TEST_MODE', true),
        ],
    ],

    /* Gift card, wrapping, personal label, subscription. */
    /* refund_grace_days: the least a card can be spent after a refund is loaded back onto it. */
    'gift_card' => ['min' => 50000, 'max' => 500000, 'years' => 2, 'refund_grace_days' => 30],
    'gift_wrap' => ['box_price' => 14900, 'note_chars' => 200, 'exchange_days' => 14],
    'label' => ['price' => 15000, 'days' => 2, 'chars' => 28],
    'subscription' => ['discount' => 10, 'intervals' => [1, 2, 3], 'default' => 2],

    /* Build your own set (box-builder): how many products, the discount (%) on them. */
    'box_set' => ['size' => 3, 'discount' => 15],

    /*
     * Discovery set (discovery-program): after the set is bought, a code for
     * a full-size candle: kuruş off the 220 g and the 450 g, days it lasts.
     */
    'discovery' => ['off' => 30000, 'off_large' => 40000, 'days' => 30],

    /*
     * Instalments page: the example amount and the card programmes. The
     * counts and the interest come from config/payments.php › installments.
     */
    'installments' => [
        'example' => 125000,
        'programs' => [
            ['name' => 'Bonus', 'free' => [2, 3], 'extra' => [6, 9]],
            ['name' => 'World', 'free' => [2, 3], 'extra' => [6, 9]],
            ['name' => 'Maximum', 'free' => [2, 3], 'extra' => [6]],
            ['name' => 'Axess', 'free' => [2, 3], 'extra' => [6]],
            ['name' => 'CardFinans', 'free' => [2, 3], 'extra' => [6]],
            ['name' => 'Paraf', 'free' => [2, 3], 'extra' => [6]],
        ],
    ],

    /* A delivered order's products can be reviewed for this many days. */
    'review_days' => 30,

    /* The newsletter's sender (confirmation and campaigns); the shop's address when empty. */
    'newsletter_from' => env('SHOP_NEWSLETTER_FROM'),

    /* Corporate price list (decision 0115): min, max, discount %, lead time in working days. */
    'corporate_tiers' => [
        ['min' => 25, 'max' => 49, 'discount' => 10, 'days' => 5],
        ['min' => 50, 'max' => 99, 'discount' => 15, 'days' => 7],
        ['min' => 100, 'max' => null, 'discount' => 20, 'days' => 10],
    ],

    /* Returns. */
    'return_days' => 14,
    'return_code_days' => 7,

    /*
     * Company details (TTK 1524, Bilgi Toplumu Hizmetleri). Placeholders until
     * launch (open question 15); every page and e-mail reads them from here.
     */
    'company' => [
        'legal' => 'FEVEHAN AŞ',
        'mersis' => '0000000000000000',
        'address' => 'Moda Cad. No.: 1, Kadıköy / İstanbul',
        'email' => 'info@fevehan.com',
        'phone' => '0850 000 00 00',
        'phone_e164' => '+908500000000',
        'whatsapp' => 'https://wa.me/908500000000',
        'hours' => '09:00–18:00',
        'kep' => 'fevehan@hs01.kep.tr',
        'tax' => 'Kadıköy Vergi Dairesi 0000000000',
        'registry' => 'İstanbul Ticaret Sicili Müdürlüğü, sicil numarası 000000',
        'capital' => "1.000.000,00\u{00A0}TL (tamamı ödenmiş)",
        'board' => 'Yönetim kurulu başkanı: Ad Soyad',
        'etbis' => 'ETBİS kayıt no. 0000000000000000',
        'vat_id' => 'TR0000000000',
        'accessibility' => 'info@fevehan.com',
        'recall' => 'info@fevehan.com',
        'careers' => 'info@fevehan.com',
        'wholesale' => 'info@fevehan.com',
        'corporate' => 'info@fevehan.com',
        'live_hours' => '09:00–22:00',
        'founded' => 2025,
        'press' => 'info@fevehan.com',
    ],

    'social' => [
        'Facebook' => 'https://www.facebook.com/fevehan/',
        'Instagram' => 'https://www.instagram.com/fevehan',
        'Pinterest' => 'https://www.pinterest.com/FEVEHAN/',
        'X' => 'https://x.com/fevehancom',
        'YouTube' => 'https://www.youtube.com/@FEVEHAN',
        'LinkedIn' => 'https://www.linkedin.com/company/fevehan/',
    ],

    /* Store pages of the native apps; an empty link hides its badge. */
    'apps' => [
        'ios' => 'https://apps.apple.com/tr/app/id0000000000',
        'android' => 'https://play.google.com/store/apps/details?id=com.fevehan.app',
    ],

    /* Phone countries with a flag (ui.PHONE_COUNTRIES + PHONE_COUNTRIES_MORE). */
    'phone_countries' => [
        'TR' => '+90', 'DE' => '+49', 'NL' => '+31', 'GB' => '+44', 'FR' => '+33', 'AZ' => '+994', 'US' => '+1',
    ],
    'phone_countries_more' => [
        'AT' => '+43', 'BE' => '+32', 'CH' => '+41', 'SE' => '+46', 'DK' => '+45', 'NO' => '+47', 'IT' => '+39',
        'GR' => '+30', 'BG' => '+359', 'CY' => '+357', 'GE' => '+995', 'RU' => '+7', 'UA' => '+380', 'CA' => '+1',
        'AE' => '+971', 'SA' => '+966', 'QA' => '+974', 'IQ' => '+964', 'AU' => '+61',
    ],

    /* Mega menu (decision 0064): columns | visual | products. */
    'mega' => ['layout' => 'products', 'counts' => true, 'promo' => true],

    /*
     * Currencies shown approximately; payment is always in TRY (decision
     * 0065). All three are on; USD and EUR are offered once a rate is known
     * (the panel's manual `rate`, else the daily rate of `currency:rates`).
     */
    'currencies' => [
        'TRY' => ['label' => 'TL · ₺', 'name' => 'Türk lirası', 'active' => true],
        'USD' => ['label' => 'USD · $', 'name' => 'ABD doları', 'active' => true],
        'EUR' => ['label' => 'EUR · €', 'name' => 'Euro', 'active' => true],
    ],

    /*
     * The daily rates' source (the central bank's public table, selling
     * rate) and how many days a fetched rate is trusted after the last
     * successful fetch; older than that, the currency is not offered.
     */
    'exchange' => [
        'source' => env('EXCHANGE_RATES_URL', 'https://www.tcmb.gov.tr/kurlar/today.xml'),
        'max_age_days' => 7,
    ],

    /*
     * The gift season (admin setting `season` overrides it): name, the last
     * order day (month-day or a full date) and the name as "… yetişmesi
     * için" needs it (Turkish dative). Gift guide, announcement, product page.
     */
    'season' => ['name' => 'Yılbaşı', 'last_order' => '12-22', 'goal' => 'Yılbaşına'],

    /*
     * Pre-launch lock (coming-soon page): while enabled, the storefront
     * answers with the coming-soon page; the invite password opens it.
     */
    /* Team addresses for internal notices (low-stock summary, new forms); comma separated in .env. */
    'team_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('SHOP_TEAM_EMAILS', ''))))),

    /* The panel password the demo seeder gives the owner; empty: a random one (never in the repository). */
    'seed_admin_password' => env('SEED_ADMIN_PASSWORD'),

    'prelaunch' => [
        'enabled' => (bool) env('SHOP_PRELAUNCH', false),
        'password' => env('SHOP_PRELAUNCH_PASSWORD'),
    ],

    /* Stock alerts on lists (theme setting). */
    'stock_alert_in_lists' => true,
    'low_stock_threshold' => 5,

    /* Popular searches of the search palette (admin: settings). */
    'popular_searches' => ['Sedir', 'Lavanta', 'Hediye Seti', 'Difüzör Dolumu', 'Tütsü'],

    /* Where a security report goes (/.well-known/security.txt): an address or a link; empty means the company e-mail. */
    'security_contact' => env('SHOP_SECURITY_CONTACT'),

    /* Google Analytics 4 (decision 0081): loaded only after analytics consent. */
    'ga4' => env('GA4_MEASUREMENT_ID'),

    /* The Measurement Protocol secret (GA4 › Admin › Data Streams): server-side purchase and refund events. Never in a file. */
    'ga4_api_secret' => env('GA4_API_SECRET'),
];
