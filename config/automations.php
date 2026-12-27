<?php

/*
|--------------------------------------------------------------------------
| Automations: defaults of every switch, delay and limit
|--------------------------------------------------------------------------
|
| Docs: docs/30-operations/40-automations.md (triggers, timing, channels)
| and docs/10-design-system/75-emails.md (templates). The panel (Filament ›
| Ayarlar › Otomasyonlar) overrides any key with the setting
| "automations.<name>" (a JSON object with the same keys); what it leaves
| out falls back to these values. Read through
| App\Domain\Notifications\AutomationSettings, never config() directly.
|
| Delays are minutes, hours or days as the key says; clock times are
| "HH:MM" in the shop's time zone (app.timezone).
|
*/

return [

    /*
     * Commercial e-mails (templates marked "İzinli"): sent only with
     * marketing consent (İYS), 08:00–21:00 in the shop's time zone, at
     * most weekly_limit a week and daily_limit a day to one person
     * (style guide › Sending).
     */
    'marketing' => [
        'window_start' => '08:00',
        'window_end' => '21:00',
        'weekly_limit' => 2,
        'daily_limit' => 1,
    ],

    /* Tekrar Stokta: first as many people as units in stock, the rest wave_delay minutes later. */
    'back_in_stock' => [
        'enabled' => true,
        'waves' => true,
        'wave_delay' => 60,
        'sms' => false,
    ],

    /* Terk Edilmiş Sepet: first reminder first_delay minutes after checkout, the last second_delay minutes after the first. */
    'abandoned_cart' => [
        'enabled' => true,
        'first_delay' => 60,
        'second' => true,
        'second_delay' => 1440,
        'restart_days' => 7,
    ],

    /* Ürün Yorumları: request request_delay days after delivery, one reminder reminder_delay days after the request. */
    'reviews' => [
        'enabled' => true,
        'request_delay' => 3,
        'reminder' => true,
        'reminder_delay' => 7,
        'window_days' => 7,
    ],

    /* Memnuniyet Sorusu (NPS): delay days after delivery at "at", marketing consent only; one customer at most once in cooldown_days. */
    'satisfaction' => [
        'enabled' => true,
        'delay' => 21,
        'at' => '10:00',
        'cooldown_days' => 365,
    ],

    /* Havale Hatırlatma: days_before the last payment day, at "at"; e-mail and SMS. */
    'transfer_reminder' => [
        'enabled' => true,
        'days_before' => 1,
        'at' => '10:00',
        'sms' => true,
    ],

    /* Havale Ödeme Kontrol: cancel unpaid transfer orders after transfer_due_at and put the stock back. */
    'transfer_check' => [
        'auto_cancel' => true,
    ],

    /* Düşük Stok Uyarısı: daily digest to the team at "at"; instant e-mail when a size sells out. */
    'low_stock' => [
        'enabled' => true,
        'at' => '09:00',
        'threshold' => 5,
        'recipients' => [],
        'instant' => false,
    ],

    /* İlk Yakış Önerisi: delay days after delivery at "at"; once per customer in cooldown_days. */
    'first_burn' => [
        'enabled' => true,
        'delay' => 1,
        'at' => '10:00',
        'cooldown_days' => 90,
        'product_types' => ['candle'],
    ],

    /*
     * Yeniden Sipariş Hatırlatma: a burn time in hours ÷ daily_use_hours
     * from delivery (candles, candle sets); other products last as long as
     * the account's "Bitmek Üzere" estimate says (RefillEstimator). The
     * e-mail goes days_before the estimated end, at "at", once; it is a
     * refill reminder the customer sees and can switch off (Hesabım ›
     * Hatırlatıcılar).
     */
    'reorder' => [
        'enabled' => true,
        'daily_use_hours' => 1,
        'days_before' => 5,
        'at' => '10:00',
        'product_types' => ['candle', 'gift_set', 'incense', 'reed_diffuser', 'refill'],
    ],

    /*
     * Özel Gün Hatırlatma: the important days and personal dates a customer
     * switched on (Hesabım › Hatırlatıcılar). The e-mail goes the customer's
     * own days_before the date, at "at", once per date; marketing consent only.
     */
    'reminders' => [
        'enabled' => true,
        'at' => '09:00',
    ],

    /* Favori Bildirimi: a member's favourites that got cheaper or can be bought again, one e-mail a day at most (11:00); marketing consent only. */
    'favourites' => [
        'enabled' => true,
    ],

    /* Baktığınız Ürün: views of one product within window_days, delay_hours after the last view, once per cooldown_days. */
    'browse' => [
        'enabled' => true,
        'views' => 3,
        'window_days' => 7,
        'delay_hours' => 24,
        'cooldown_days' => 7,
    ],

    /* Puan ve Üyelik Seviyesi (docs/30-operations/50-loyalty.md): each switch on its own. */
    'loyalty' => [
        'points_earned' => true,
        'tier_upgraded' => true,
        'points_expiring' => true,
        'expiry_notice_days' => 30,
    ],

    /* Güvenlik Bildirimleri: always sent; only the new-device SMS can be switched. */
    'security' => [
        'new_device_sms' => false,
    ],

    /* İade ve Değişim: the return code also by SMS. */
    'returns' => [
        'code_sms' => true,
    ],

    /* Abonelik: the upcoming delivery notice days_before; billing: the daily run that orders and charges the deliveries. */
    'subscription' => [
        'billing' => true,
        'upcoming' => true,
        'days_before' => 3,
    ],

    /* Hediye kartı: delivered to the recipient on deliver_at (the scan runs every few minutes); a chosen day at "at", never in the middle of the night. */
    'gift_card' => [
        'enabled' => true,
        'at' => '10:00',
    ],

    /*
     * SMS: the provider adapter (App\Domain\Notifications\Sms\SmsSender).
     * "log" writes the message to the log (local, tests); "netgsm" sends it
     * with the Netgsm account below. "sender" is the approved message header.
     */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_SENDER'),
        'log_channel' => env('SMS_LOG_CHANNEL'),
        'netgsm' => [
            'usercode' => env('NETGSM_USERCODE'),
            'password' => env('NETGSM_PASSWORD'),
        ],
    ],

];
