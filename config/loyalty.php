<?php

/*
|--------------------------------------------------------------------------
| Points programme (decisions 0099, 0102)
|--------------------------------------------------------------------------
|
| The one source of the points rules: docs/30-operations/50-loyalty.md and
| design-system/src/data.py › LOYALTY. A rule changes in the spec first,
| then here; page copy never types a number. Amounts are kuruş.
|
*/

return [
    /* 1 point is worth 0,10 TL (10 kuruş); 100 points = 10,00 TL. */
    'point_value' => 10,
    'min_redeem' => 100,
    'max_redeem_share' => 0.5,
    'expiry_months' => 12,
    'expiry_notice_days' => 30,
    'return_window_days' => 14,
    'guest_claim_days' => 30,
    'refund_grace_days' => 30,
    'welcome' => 100,
    'referral' => 250,
    'referral_yearly_cap' => 10,
    'referral_friend_discount' => 15000,
    'referral_friend_min_basket' => 75000,
    'container' => 50,
    'tier_window_months' => 12,
    'early_access_hours' => 48,
    'reservation_minutes' => 30,

    /* Reviews (decision 0102). */
    'review_points' => 25,
    'review_photo_points' => 50,
    'review_coupon_percent' => 10,
    'review_coupon_days' => 30,
    'review_coupon_min' => 50000,
    'review_monthly_cap' => 5,

    /*
     * Tiers: yearly spend threshold (kuruş), points per 10 TL, birthday
     * points, benefits (Turkish keys; lang/en.json translates them).
     */
    'tiers' => [
        'member' => ['name' => 'Üye', 'threshold' => 0, 'rate' => 1.0, 'birthday' => 100, 'free_shipping' => false, 'benefits' => []],
        'silver' => ['name' => 'Gümüş', 'threshold' => 300000, 'rate' => 1.5, 'birthday' => 200, 'free_shipping' => true, 'benefits' => [
            'Her siparişte ücretsiz kargo',
        ]],
        'gold' => ['name' => 'Altın', 'threshold' => 750000, 'rate' => 2.0, 'birthday' => 300, 'free_shipping' => true, 'benefits' => [
            'Her siparişte ücretsiz kargo',
            'Yeni kokulara 48 saat erken erişim',
            'Ücretsiz kişiye özel etiket',
            'Öncelikli canlı destek',
        ]],
    ],
];
