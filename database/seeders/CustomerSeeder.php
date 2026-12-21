<?php

namespace Database\Seeders;

use App\Domain\Orders\RecordNumber;
use App\Enums\BillingType;
use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\ReferralStatus;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ReviewStatus;
use App\Enums\ShipmentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Coupon;
use App\Models\GiftCard;
use App\Models\GiftReceipt;
use App\Models\LoyaltyAccount;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\PointEntry;
use App\Models\PointRedemption;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Referral;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\StockAlert;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Wishlist;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The design system's customer and her history (data.py › CUSTOMER,
 * ADDRESSES, ORDERS, WISHLIST, SUBSCRIPTION; pages_account › RETURNS,
 * COUPONS, PAY_CARDS, PUBLISHED, the points history; pages_member ›
 * reminders, referrals, scent profile; pages_promo › gift card HK7Q and gift
 * receipt HF-2026-000012), plus the panel's administrator.
 *
 * Elif Demir (elif.demir@fevehan.com, MUS-000123) is a Gümüş member with
 * 1.240 points available and 196 waiting; every amount follows
 * config('shop') and config('loyalty'): Gümüş earns 1,5 points per 10 TL
 * and ships free, a point is worth 10 kuruş.
 */
class CustomerSeeder extends Seeder
{
    private const PASSWORD = 'password';

    private User $customer;

    private Address $home;

    private Address $work;

    private PaymentMethod $visa;

    private PaymentMethod $mastercard;

    private Subscription $subscription;

    /** @var array<string, Order> */
    private array $orders = [];

    /** @var array<string, Coupon> */
    private array $coupons = [];

    /** @var array<string, Product> */
    private array $products = [];

    /** The photo review whose points the ledger records. */
    private ?Review $rewardedReview = null;

    public function run(): void
    {
        $this->seedAdministrator();

        // The demo customer shops the demo catalogue; a shop that sells something else gets none.
        if (! Product::query()->whereSlug('amber-ve-sedir', 'tr')->exists()) {
            return;
        }

        $this->seedCustomer();
        $this->seedPaymentMethods();
        $this->seedCoupons();
        $this->seedSubscription();
        $this->seedOrders();
        $this->seedReturns();
        $this->seedGiftCard();
        $this->seedGiftReceipt();
        $this->seedReviews();
        $this->seedLoyalty();
        $this->seedReferrals();
        $this->seedWishlist();
        $this->seedStockAlerts();
        $this->seedReminders();
        $this->reserveRecordNumbers();
    }

    private function seedAdministrator(): void
    {
        User::query()->forceCreate([
            'first_name' => 'Yönetici',
            'last_name' => 'FEVEHAN',
            'email' => 'info@fevehan.com',
            'password' => Hash::make(config('shop.seed_admin_password') ?: Str::password(24)),
            'email_verified_at' => '2026-01-05 09:00:00',
            'is_admin' => true,
            'role' => UserRole::Admin,
            'created_at' => '2026-01-05 09:00:00',
            'updated_at' => '2026-01-05 09:00:00',
        ]);
    }

    private function seedCustomer(): void
    {
        $this->customer = User::query()->forceCreate([
            'customer_number' => 'MUS-000123',
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'email' => 'elif.demir@fevehan.com',
            'phone' => '+905320000000',
            'phone_country' => 'TR',
            'password' => Hash::make(self::PASSWORD),
            'locale' => 'tr',
            'birth_date' => '1992-10-09',
            'email_verified_at' => '2024-10-15 20:12:00',
            'phone_verified_at' => '2024-10-15 20:14:00',
            'role' => UserRole::Customer,
            'marketing_email' => true,
            'marketing_sms' => false,
            'marketing_phone' => false,
            'marketing_consented_at' => '2024-10-15 20:12:00',
            'referral_code' => 'elif250',
            'notification_preferences' => [
                'refill' => true,
                'back_in_stock' => true,
                'price_drop' => true,
                'occasions' => true,
            ],
            'scent_profile' => [
                'families' => ['woody', 'spicy', 'citrus'],
                'avoid' => ['vanilla'],
                'strength' => 'medium',
                'rooms' => ['living', 'bedroom'],
                'affinity' => ['woody' => 82, 'spicy' => 64, 'citrus' => 41, 'fresh' => 28, 'floral' => 12],
                'finder_answered_at' => '2026-10-12',
            ],
            'password_changed_at' => '2026-09-18 21:30:00',
            'last_login_at' => '2026-12-17 20:45:00',
            'created_at' => '2024-10-15 20:12:00',
            'updated_at' => '2026-12-17 20:45:00',
        ]);

        $this->home = $this->customer->addresses()->create([
            'title' => 'Ev',
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'phone' => '+905320000000',
            'phone_country' => 'TR',
            'city_id' => 34,
            'district_id' => 1421,
            'place_id' => 40512,
            'line' => 'Moda Cad. No.: 12 D.: 4',
            'postal_code' => '34710',
            'billing_type' => BillingType::Individual,
            'is_default' => true,
            'is_billing_default' => true,
        ]);

        $this->work = $this->customer->addresses()->create([
            'title' => 'İş',
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'phone' => '+905320000000',
            'phone_country' => 'TR',
            'city_id' => 34,
            'district_id' => 1663,
            'place_id' => 40691,
            'line' => 'Büyükdere Cad. No.: 185 Kat: 7',
            'postal_code' => '34394',
            'delivery_note' => 'Mesai saatlerinde resepsiyona bırakılabilir.',
            'billing_type' => BillingType::Individual,
            'is_default' => false,
            'is_billing_default' => false,
        ]);
    }

    /** PAY_CARDS: the tokens are the provider's card keys (encrypted at rest). */
    private function seedPaymentMethods(): void
    {
        $this->visa = $this->customer->paymentMethods()->create([
            'provider' => 'iyzico',
            'token' => 'card-user-key-elif-visa-4242',
            'brand' => 'Visa',
            'last4' => '4242',
            'exp_month' => 8,
            'exp_year' => 2028,
            'holder' => 'ELİF DEMİR',
            'issuer' => 'Garanti BBVA · Bonus',
            'is_default' => true,
        ]);

        $this->mastercard = $this->customer->paymentMethods()->create([
            'provider' => 'iyzico',
            'token' => 'card-user-key-elif-mastercard-1881',
            'brand' => 'Mastercard',
            'last4' => '1881',
            'exp_month' => 2,
            'exp_year' => 2027,
            'holder' => 'ELİF DEMİR',
            'issuer' => 'İş Bankası · Maximum',
            'is_default' => false,
        ]);
    }

    /**
     * Public codes (KIS15, HOSGELDIN10, YILBASI20) and Elif's own
     * (YORUM-8K2Q, DOGUMGUNU15, KARGO0, YAZ20); config('loyalty') sets the
     * review reward.
     */
    private function seedCoupons(): void
    {
        $rows = [
            'KIS15' => [
                'type' => CouponType::Percent, 'value' => 15, 'min_basket' => 100000,
                'product_types' => ['candle', 'reed_diffuser'],
                'starts_at' => '2026-12-01 00:00:00', 'expires_at' => '2026-12-31 23:59:59',
                'source' => CouponSource::Campaign,
                'source_label' => ['tr' => 'Kış Kampanyası', 'en' => 'Winter Offer'],
                'description' => ['tr' => 'Mum ve difüzörlerde geçerli.', 'en' => 'Valid on candles and diffusers.'],
                'is_combinable' => false, 'used_count' => 1,
            ],
            'HOSGELDIN10' => [
                'type' => CouponType::Percent, 'value' => 10, 'min_basket' => 0, 'per_user_limit' => 1,
                'starts_at' => '2026-01-01 00:00:00', 'expires_at' => '2027-01-31 23:59:59',
                'source' => CouponSource::Newsletter,
                'description' => ['tr' => 'Bülten aboneliğiyle gelen, ilk siparişe özel indirim.', 'en' => 'A first-order discount that comes with the newsletter.'],
                'is_combinable' => false,
            ],
            'YILBASI20' => [
                'type' => CouponType::Percent, 'value' => 20, 'min_basket' => 0,
                'product_types' => ['candle', 'reed_diffuser', 'room_spray'],
                'starts_at' => '2025-12-01 00:00:00', 'expires_at' => '2026-01-05 23:59:59',
                'source' => CouponSource::Campaign,
                'source_label' => ['tr' => 'Yılbaşı 2025 Kampanyası', 'en' => 'New Year 2025 Offer'],
                'description' => ['tr' => 'Kış kokularında geçerliydi.', 'en' => 'Was valid on winter scents.'],
            ],
            'YORUM-8K2Q' => [
                'type' => CouponType::Percent, 'value' => (int) config('loyalty.review_coupon_percent'),
                'min_basket' => (int) config('loyalty.review_coupon_min'),
                'starts_at' => '2026-12-06 12:00:00', 'expires_at' => '2027-01-15 23:59:59',
                'single_use' => true, 'per_user_limit' => 1, 'user_id' => $this->customer->getKey(),
                'source' => CouponSource::Review,
                'description' => ['tr' => 'Kuru Gül değerlendirmeniz için teşekkürler.', 'en' => 'Thank you for your Dried Rose review.'],
                'is_combinable' => false,
            ],
            'DOGUMGUNU15' => [
                'type' => CouponType::Percent, 'value' => 15, 'min_basket' => 75000,
                'starts_at' => '2026-10-09 00:00:00', 'expires_at' => '2027-02-28 23:59:59',
                'single_use' => true, 'per_user_limit' => 1, 'user_id' => $this->customer->getKey(),
                'source' => CouponSource::Birthday,
                'description' => ['tr' => 'Doğum gününüz için.', 'en' => 'For your birthday.'],
                'is_combinable' => false,
            ],
            'KARGO0' => [
                'type' => CouponType::FreeShipping, 'value' => 0, 'min_basket' => 0,
                'starts_at' => '2026-12-01 00:00:00', 'expires_at' => '2027-01-15 23:59:59',
                'single_use' => true, 'per_user_limit' => 1, 'user_id' => $this->customer->getKey(),
                'source' => CouponSource::Tier,
                'source_label' => ['tr' => 'Gümüş Üyelik', 'en' => 'Silver Membership'],
                'description' => ['tr' => 'Bir siparişte, tutardan bağımsız.', 'en' => 'On one order, whatever the amount.'],
                'is_combinable' => true,
            ],
            'YAZ20' => [
                'type' => CouponType::Percent, 'value' => 20, 'min_basket' => 0,
                'starts_at' => '2026-07-01 00:00:00', 'expires_at' => '2026-08-31 23:59:59',
                'single_use' => true, 'per_user_limit' => 1, 'user_id' => $this->customer->getKey(),
                'source' => CouponSource::Campaign,
                'description' => ['tr' => 'Yaz kampanyası.', 'en' => 'Summer offer.'],
                'is_combinable' => false,
            ],
        ];

        foreach ($rows as $code => $row) {
            $this->coupons[$code] = Coupon::query()->create(['code' => $code] + $row);
        }
    }

    private function seedSubscription(): void
    {
        $this->subscription = Subscription::query()->forceCreate([
            'number' => 'ABN-2026-000012',
            'user_id' => $this->customer->getKey(),
            'product_variant_id' => $this->variant('amber-ve-sedir-dolum')->getKey(),
            'quantity' => 1,
            'interval_months' => 2,
            'next_delivery_at' => '2026-12-20',
            'status' => SubscriptionStatus::Active,
            'discount' => (int) config('shop.subscription.discount'),
            'address_id' => $this->home->getKey(),
            'payment_method_id' => $this->visa->getKey(),
            'started_at' => '2026-10-20',
            'created_at' => '2026-10-20 18:05:00',
            'updated_at' => '2026-10-20 18:05:00',
        ]);
    }

    private function seedOrders(): void
    {
        $this->seedOrder('ORD-2026-000188', [
            'status' => OrderStatus::Delivered,
            'placed_at' => '2026-10-20 18:05',
            'shipped_at' => '2026-10-21 16:10',
            'delivered_at' => '2026-10-22 13:20',
            'finalized_at' => '2026-11-05 00:00',
            'subscription_id' => $this->subscription->getKey(),
            'tracking_number' => '123456780188',
        ], [
            ['amber-ve-sedir-dolum', null, 1, ['subscription' => true, 'discount' => (int) config('shop.subscription.discount')], 71100, 79000],
        ], $this->visa);

        $this->seedOrder('ORD-2026-000203', [
            'status' => OrderStatus::Delivered,
            'placed_at' => '2026-11-06 20:30',
            'shipped_at' => '2026-11-07 15:45',
            'delivered_at' => '2026-11-08 11:50',
            'finalized_at' => '2026-11-22 00:00',
            'points_used' => 300,
            'tracking_number' => '123456780203',
        ], [
            ['bal-ve-vanilya', '100 ml', 1],
        ], $this->visa);

        $this->seedOrder('ORD-2026-000255', [
            'status' => OrderStatus::Returned,
            'payment_status' => PaymentStatus::Refunded,
            'placed_at' => '2026-11-21 12:15',
            'shipped_at' => '2026-11-21 16:30',
            'delivered_at' => '2026-11-23 10:40',
            'tracking_number' => '123456780255',
        ], [
            ['pembe-biber', null, 1],
        ], $this->visa);

        $this->seedOrder('ORD-2026-000287', [
            'status' => OrderStatus::Delivered,
            'placed_at' => '2026-12-02 19:25',
            'shipped_at' => '2026-12-03 16:30',
            'delivered_at' => '2026-12-04 14:32',
            'delivery_note' => 'Kapının önüne bırakıldı · Kurye: Murat Y.',
            'gift_card_total' => 75000,
            'tracking_number' => '123456780287',
        ], [
            ['kuru-gul', '200 ml', 1],
            ['yesil-incir', '100 ml', 1],
            ['beyaz-ada-cayi', null, 1],
        ], $this->visa);

        $this->seedOrder('ORD-2026-000301', [
            'status' => OrderStatus::PendingPayment,
            'payment_method' => PaymentMethodType::BankTransfer,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => '2026-12-11 15:20',
            'transfer_due_at' => '2026-12-18 23:59',
        ], [
            ['beyaz-ada-cayi', null, 1],
            ['paculi', null, 1],
            ['yesil-cay', null, 1],
        ]);

        $this->seedOrder('ORD-2026-000318', [
            'status' => OrderStatus::Shipped,
            'placed_at' => '2026-12-14 21:08',
            'shipped_at' => '2026-12-15 16:40',
            'estimated_delivery_from' => '2026-12-17',
            'estimated_delivery_to' => '2026-12-17',
            'coupon_code' => 'KIS15',
            'gift_wrap' => true,
            'gift_receipt' => true,
            'gift_message' => 'Yeni evin hayırlı olsun! Salonda yakarsın diye düşündüm.',
            'tracking_number' => '123456789012',
        ], [
            ['amber-ve-sedir', '220 g', 2, ['gift_wrap' => true]],
            ['yesil-incir', '100 ml', 1],
        ], $this->visa);

        $this->seedOrder('ORD-2026-000321', [
            'status' => OrderStatus::Processing,
            'placed_at' => '2026-12-16 09:40',
            'estimated_delivery_from' => '2026-12-17',
            'estimated_delivery_to' => '2026-12-18',
        ], [
            ['beyaz-ada-cayi', null, 1],
            ['kuru-gul', '200 ml', 1],
        ], $this->mastercard);
    }

    /**
     * One order with its lines, totals, payment, events and shipment.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: ?string, 2: int, 3?: array<string, mixed>, 4?: int, 5?: int}>  $lines  slug, size, quantity, options, unit price, compare-at price
     */
    private function seedOrder(string $number, array $attributes, array $lines, ?PaymentMethod $card = null): void
    {
        $placedAt = CarbonImmutable::parse($attributes['placed_at']);
        $method = $attributes['payment_method'] ?? PaymentMethodType::Card;
        $status = $attributes['status'];

        $subtotal = 0;
        $discountable = 0;
        $prepared = [];

        foreach ($lines as $line) {
            [$slug, $size, $quantity] = $line;
            $variant = $this->variant($slug, $size);
            $unitPrice = $line[4] ?? $variant->price;
            $prepared[] = [$variant, $quantity, $line[3] ?? [], $unitPrice, $line[5] ?? $variant->compare_at_price];
            $subtotal += $unitPrice * $quantity;

            $coupon = isset($attributes['coupon_code']) ? $this->coupons[$attributes['coupon_code']] : null;

            if ($coupon !== null && in_array($variant->product->type->value, $coupon->product_types ?? [], true)) {
                $discountable += $unitPrice * $quantity;
            }
        }

        $discount = isset($attributes['coupon_code']) ? $this->coupons[$attributes['coupon_code']]->discountFor($discountable) : 0;
        $pointsUsed = $attributes['points_used'] ?? 0;
        $pointsValue = $pointsUsed * (int) config('loyalty.point_value');
        $afterDiscounts = $subtotal - $discount - $pointsValue;
        $transferDiscount = $method === PaymentMethodType::BankTransfer
            ? intdiv($afterDiscounts * (int) config('shop.transfer_rate'), 100)
            : 0;
        $grandTotal = $afterDiscounts - $transferDiscount;
        $giftCardTotal = $attributes['gift_card_total'] ?? 0;
        $paid = $status !== OrderStatus::PendingPayment;

        $order = Order::query()->forceCreate([
            'number' => $number,
            'user_id' => $this->customer->getKey(),
            'subscription_id' => $attributes['subscription_id'] ?? null,
            'status' => $status,
            'payment_method' => $method,
            'payment_status' => $attributes['payment_status'] ?? ($paid ? PaymentStatus::Paid : PaymentStatus::Pending),
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'shipping_total' => 0,
            'cod_fee' => 0,
            'gift_wrap_total' => 0,
            'transfer_discount' => $transferDiscount,
            'points_used' => $pointsUsed,
            'points_value' => $pointsValue,
            'gift_card_total' => $giftCardTotal,
            'tax_total' => $grandTotal - intdiv($grandTotal * 100, 100 + (int) config('shop.vat_rate')),
            'grand_total' => $grandTotal,
            'email' => $this->customer->email,
            'phone' => $this->customer->phone,
            'locale' => 'tr',
            'shipping_address' => $this->home->toSnapshot(),
            'billing_address' => $this->home->toSnapshot(),
            'coupon_code' => $attributes['coupon_code'] ?? null,
            'gift_wrap' => $attributes['gift_wrap'] ?? false,
            'gift_message' => $attributes['gift_message'] ?? null,
            'gift_receipt' => $attributes['gift_receipt'] ?? false,
            'carrier' => isset($attributes['shipped_at']) ? 'yurtici' : null,
            'tracking_number' => $attributes['tracking_number'] ?? null,
            'points_rate' => LoyaltyTier::Silver->rate(),
            'placed_at' => $placedAt,
            'paid_at' => $paid ? $placedAt->addMinute() : null,
            'shipped_at' => $attributes['shipped_at'] ?? null,
            'estimated_delivery_from' => $attributes['estimated_delivery_from'] ?? null,
            'estimated_delivery_to' => $attributes['estimated_delivery_to'] ?? null,
            'delivered_at' => $attributes['delivered_at'] ?? null,
            'delivery_note' => $attributes['delivery_note'] ?? null,
            'transfer_due_at' => $attributes['transfer_due_at'] ?? null,
            'finalized_at' => $attributes['finalized_at'] ?? null,
            'created_at' => $placedAt,
            'updated_at' => CarbonImmutable::parse($attributes['delivered_at'] ?? $attributes['shipped_at'] ?? $attributes['placed_at']),
        ]);

        foreach ($prepared as [$variant, $quantity, $options, $unitPrice, $compareAt]) {
            $order->items()->create([
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->getKey(),
                'name' => $variant->product->getTranslations('name'),
                'variant_name' => $variant->getTranslations('name'),
                'sku' => $variant->sku,
                'unit_price' => $unitPrice,
                'compare_at_price' => $compareAt,
                'quantity' => $quantity,
                'line_total' => $unitPrice * $quantity,
                'options' => $options === [] ? null : $options,
                'returned_quantity' => $status === OrderStatus::Returned ? $quantity : 0,
            ]);
        }

        if ($discount > 0) {
            $order->couponRedemptions()->create([
                'coupon_id' => $this->coupons[$attributes['coupon_code']]->getKey(),
                'user_id' => $this->customer->getKey(),
                'amount' => $discount,
            ]);
        }

        $this->seedPayment($order, $method, $card, $grandTotal - $giftCardTotal);
        $this->seedTracking($order);

        $this->orders[$number] = $order;
    }

    private function seedPayment(Order $order, PaymentMethodType $method, ?PaymentMethod $card, int $amount): void
    {
        $refunded = $order->payment_status === PaymentStatus::Refunded;

        $order->payments()->create([
            'payment_method_id' => $card?->getKey(),
            'provider' => $method === PaymentMethodType::Card ? 'iyzico' : 'bank',
            'method' => $method,
            'status' => $order->payment_status,
            'amount' => $amount,
            'refunded_amount' => $refunded ? $amount : 0,
            'reference' => $method === PaymentMethodType::Card ? 'IYZ-'.substr($order->number, -6).'-1' : $order->number,
            'installments' => 1,
            'card_brand' => $card?->brand,
            'card_last4' => $card?->last4,
            'paid_at' => $order->paid_at,
        ]);
    }

    /** The order's events and, once it has left, its shipment (order_track). */
    private function seedTracking(Order $order): void
    {
        $placed = $order->placed_at->toImmutable();
        $events = [['received', $placed, null, false]];

        if ($order->paid_at !== null && $order->payment_method !== PaymentMethodType::Card) {
            $events[] = ['payment_received', $order->paid_at->toImmutable(), null, false];
        }

        if ($order->shipped_at !== null) {
            $shipped = $order->shipped_at->toImmutable();
            $events[] = ['prepared', $shipped->setTime(10, 15), 'Atölye, Kadıköy', false];
            $events[] = ['shipped', $shipped, 'Yurtiçi Kargo', false];

            if ($order->delivered_at !== null) {
                $delivered = $order->delivered_at->toImmutable();
                $events[] = ['out_for_delivery', $delivered->setTime(9, 10), 'Kadıköy şubesi', false];
                $events[] = ['delivered', $delivered, 'Kadıköy', false];
            } else {
                $events[] = ['transfer_centre', $shipped->addDay()->setTime(7, 20), 'İstanbul Anadolu', false];
                $events[] = ['out_for_delivery', $order->estimated_delivery_from->toImmutable()->setTime(9, 0), 'Kadıköy şubesi', true];
            }
        }

        if ($order->status === OrderStatus::Returned) {
            $events[] = ['returned', CarbonImmutable::parse('2026-11-28 11:00'), null, false];
            $events[] = ['refunded', CarbonImmutable::parse('2026-11-28 11:05'), null, false];
        }

        foreach ($events as [$status, $at, $location, $estimate]) {
            $order->events()->create([
                'status' => $status,
                'location' => $location,
                'is_estimate' => $estimate,
                'notify_customer' => in_array($status, ['shipped', 'delivered', 'refunded'], true),
                'happened_at' => $at,
            ]);
        }

        if ($order->shipped_at === null) {
            return;
        }

        $delivered = $order->delivered_at !== null;

        $order->shipments()->create([
            'carrier' => 'yurtici',
            'tracking_number' => $order->tracking_number,
            'status' => $delivered ? ShipmentStatus::Delivered : ShipmentStatus::InTransit,
            'events' => collect($events)
                ->filter(fn (array $event): bool => in_array($event[0], ['shipped', 'transfer_centre', 'out_for_delivery', 'delivered'], true) && ! $event[3])
                ->map(fn (array $event): array => ['status' => $event[0], 'at' => $event[1]->toIso8601String(), 'location' => $event[2]])
                ->values()
                ->all(),
            'delivered_to' => $delivered ? $order->delivery_note ?? 'Alıcının kendisine teslim edildi' : null,
            'shipped_at' => $order->shipped_at,
            'delivered_at' => $order->delivered_at,
        ]);
    }

    private function seedReturns(): void
    {
        $refunded = $this->orders['ORD-2026-000255'];

        $done = ReturnRequest::query()->forceCreate([
            'number' => 'IAD-2026-000031',
            'order_id' => $refunded->getKey(),
            'user_id' => $this->customer->getKey(),
            'status' => ReturnStatus::Refunded,
            'resolution' => ReturnResolution::Refund,
            'reason' => 'disliked_scent',
            'refund_amount' => 69000,
            'refund_to' => 'original',
            'return_method' => 'drop_off',
            'return_code' => 'YK-48 117 302',
            'return_code_expires_at' => '2026-12-01',
            'carrier' => 'yurtici',
            'tracking_number' => '998877660031',
            'received_at' => '2026-11-27 10:20',
            'refunded_at' => '2026-11-28 11:05',
            'created_at' => '2026-11-24 09:30',
            'updated_at' => '2026-11-28 11:05',
        ]);

        $line = $refunded->items()->firstOrFail();
        $done->items()->create(['order_item_id' => $line->getKey(), 'quantity' => 1, 'refund_amount' => 69000]);

        $delivered = $this->orders['ORD-2026-000287'];

        $open = ReturnRequest::query()->forceCreate([
            'number' => 'IAD-2026-000045',
            'order_id' => $delivered->getKey(),
            'user_id' => $this->customer->getKey(),
            'status' => ReturnStatus::Inspecting,
            'resolution' => ReturnResolution::Refund,
            'reason' => 'disliked_scent',
            'refund_amount' => 119000,
            'refund_to' => 'original',
            'return_method' => 'drop_off',
            'return_code' => 'YK-48 213 907',
            'return_code_expires_at' => '2026-12-24',
            'carrier' => 'yurtici',
            'tracking_number' => '998877660045',
            'received_at' => '2026-12-14 11:05',
            'inspect_by' => '2026-12-16 18:00',
            'created_at' => '2026-12-10 10:12',
            'updated_at' => '2026-12-14 11:05',
        ]);

        $line = $delivered->items()->where('sku', $this->variant('kuru-gul', '200 ml')->sku)->firstOrFail();
        $open->items()->create(['order_item_id' => $line->getKey(), 'quantity' => 1, 'refund_amount' => 119000]);
    }

    /** HK7Q-2M9X-4PLD: 1.000 TL from Ayşe Kaya, 750 TL spent on ORD-2026-000287. */
    private function seedGiftCard(): void
    {
        $card = GiftCard::query()->forceCreate([
            'code' => 'HK7Q-2M9X-4PLD',
            'initial_amount' => 100000,
            'balance' => 25000,
            'expires_at' => '2028-11-24',
            'user_id' => $this->customer->getKey(),
            'recipient_name' => 'Elif Demir',
            'recipient_email' => $this->customer->email,
            'sender_name' => 'Ayşe Kaya',
            'message' => 'Yeni evin hayırlı olsun! Kokusunu sen seç diye düşündüm.',
            'deliver_at' => '2026-11-24 10:00',
            'delivered_at' => '2026-11-24 10:00',
            'is_active' => true,
            'created_at' => '2026-11-24 09:40',
            'updated_at' => '2026-12-02 19:25',
        ]);

        $card->transactions()->create([
            'amount' => 100000,
            'balance_after' => 100000,
            'note' => ['tr' => 'Kart yüklendi', 'en' => 'Card loaded'],
            'created_at' => '2026-11-24 10:00',
        ]);

        $card->transactions()->create([
            'order_id' => $this->orders['ORD-2026-000287']->getKey(),
            'amount' => -75000,
            'balance_after' => 25000,
            'created_at' => '2026-12-02 19:25',
        ]);
    }

    /** HF-2026-000012: the gift-wrapped order's receipt for its recipient, without prices. */
    private function seedGiftReceipt(): void
    {
        $order = $this->orders['ORD-2026-000318'];

        GiftReceipt::query()->forceCreate([
            'number' => 'HF-2026-000012',
            'order_id' => $order->getKey(),
            'recipient_name' => 'Deniz',
            'sender_name' => 'Elif',
            'message' => $order->gift_message,
            'items' => $order->items()->get()->map(fn (OrderItem $item): array => [
                'order_item_id' => $item->getKey(),
                'product_id' => $item->product_id,
                'name' => $item->getTranslations('name'),
                'variant_name' => $item->getTranslations('variant_name'),
                'quantity' => $item->quantity,
            ])->all(),
            'expires_at' => '2027-01-14',
            'created_at' => '2026-12-14 21:08',
            'updated_at' => '2026-12-14 21:08',
        ]);
    }

    /** pages_account › PUBLISHED: Kuru Gül (photo, rewarded) and Bal ve Vanilya. */
    private function seedReviews(): void
    {
        $rose = $this->variant('kuru-gul', '200 ml');
        $photo = $rose->product->images()->value('path');

        $review = Review::query()->forceCreate([
            'user_id' => $this->customer->getKey(),
            'order_id' => $this->orders['ORD-2026-000287']->getKey(),
            'product_id' => $rose->product_id,
            'product_variant_id' => $rose->getKey(),
            'variant_name' => $rose->getTranslations('name'),
            'rating' => 5,
            'delivery_rating' => 5,
            'packaging_rating' => 5,
            'title' => 'Banyoda harika',
            'body' => 'Küçük banyoda bile boğmuyor; koku sabah akşam aynı.',
            'photos' => $photo !== null ? [$photo] : null,
            'status' => ReviewStatus::Published,
            'published_at' => '2026-12-06 12:00',
            'rewarded_points' => (int) config('loyalty.review_photo_points'),
            'reward_coupon_id' => $this->coupons['YORUM-8K2Q']->getKey(),
            'author_name' => 'Elif D.',
            'is_verified' => true,
            'helpful_count' => 12,
            'locale' => 'tr',
            'created_at' => '2026-12-05 21:15',
            'updated_at' => '2026-12-06 12:00',
        ]);

        $this->rewardedReview = $review;

        $honey = $this->variant('bal-ve-vanilya', '100 ml');

        Review::query()->forceCreate([
            'user_id' => $this->customer->getKey(),
            'order_id' => $this->orders['ORD-2026-000203']->getKey(),
            'product_id' => $honey->product_id,
            'product_variant_id' => $honey->getKey(),
            'variant_name' => $honey->getTranslations('name'),
            'rating' => 4,
            'title' => 'Akşamları yakıyorum',
            'body' => 'Sıcak ve tatlı; yanma süresi yazdığı gibi. Fitili kısa tutunca is yapmıyor.',
            'status' => ReviewStatus::Published,
            'published_at' => '2026-11-14 12:00',
            'author_name' => 'Elif D.',
            'is_verified' => true,
            'helpful_count' => 4,
            'locale' => 'tr',
            'created_at' => '2026-11-13 20:40',
            'updated_at' => '2026-11-14 12:00',
        ]);
    }

    /**
     * The points ledger behind the design's history: 1.240 available
     * (ORD-2025-000412 200, ORD-2026-000097 305, birthday 200, ORD-2026-000188
     * 106, ORD-2026-000203 129, referral 250, review 50), 196 waiting on
     * ORD-2026-000287 (its returned Kuru Gül line cancelled), ORD-2025-000377's
     * 300 spent on ORD-2026-000203 and 150 expired in November 2025.
     */
    private function seedLoyalty(): void
    {
        $expired = $this->pointEntry(PointEntryType::EarnOrder, PointEntryStatus::Expired, 150, 0, '2024-11-02', '2025-11-02', [
            'idempotency_key' => 'earn_order:ORD-2024-000158', 'meta' => ['order_number' => 'ORD-2024-000158'],
        ]);
        $this->pointEntry(PointEntryType::Expire, PointEntryStatus::Expired, -150, 0, '2025-11-02', null, [
            'idempotency_key' => 'expire:'.$expired->getKey(), 'meta' => ['entry_id' => $expired->getKey()],
        ]);

        $spentSource = $this->pointEntry(PointEntryType::EarnOrder, PointEntryStatus::Spent, 300, 0, '2025-11-20', '2026-11-20', [
            'idempotency_key' => 'earn_order:ORD-2025-000377', 'meta' => ['order_number' => 'ORD-2025-000377'],
        ]);
        $this->pointEntry(PointEntryType::EarnOrder, PointEntryStatus::Available, 200, 200, '2025-12-31', '2026-12-31', [
            'idempotency_key' => 'earn_order:ORD-2025-000412', 'meta' => ['order_number' => 'ORD-2025-000412'],
        ]);
        $this->pointEntry(PointEntryType::EarnOrder, PointEntryStatus::Available, 305, 305, '2026-05-20', '2027-05-20', [
            'idempotency_key' => 'earn_order:ORD-2026-000097', 'meta' => ['order_number' => 'ORD-2026-000097'],
        ]);
        $this->pointEntry(PointEntryType::Birthday, PointEntryStatus::Available, LoyaltyTier::Silver->birthdayPoints(), LoyaltyTier::Silver->birthdayPoints(), '2026-10-09', '2027-10-09', [
            'meta' => ['period' => '2026'],
        ]);

        $this->orderEarnings('ORD-2026-000188', PointEntryStatus::Available, '2026-11-05');

        $spend = $this->pointEntry(PointEntryType::Spend, PointEntryStatus::Spent, -300, 0, '2026-11-06', null, [
            'order_id' => $this->orders['ORD-2026-000203']->getKey(),
        ]);
        PointRedemption::query()->create([
            'spend_entry_id' => $spend->getKey(),
            'earn_entry_id' => $spentSource->getKey(),
            'points' => 300,
            'created_at' => '2026-11-06 20:30',
        ]);

        $this->orderEarnings('ORD-2026-000203', PointEntryStatus::Available, '2026-11-22');

        $this->pointEntry(PointEntryType::Referral, PointEntryStatus::Available, (int) config('loyalty.referral'), (int) config('loyalty.referral'), '2026-11-24', '2027-11-24', [
            'meta' => ['friend' => 'Deniz Y.'],
        ]);

        $this->orderEarnings('ORD-2026-000287', PointEntryStatus::Pending, '2026-12-18', cancelled: ['kuru-gul']);

        $review = $this->rewardedReview;
        $this->pointEntry(PointEntryType::Review, PointEntryStatus::Available, (int) config('loyalty.review_photo_points'), (int) config('loyalty.review_photo_points'), '2026-12-06', '2027-12-06', [
            'source_type' => $review?->getMorphClass(),
            'source_id' => $review?->getKey(),
            'meta' => ['product' => ['tr' => 'Kuru Gül', 'en' => 'Dried Rose'], 'photo' => true],
        ]);

        $available = (int) PointEntry::query()->where('user_id', $this->customer->getKey())->available()->sum('remaining');
        $pending = (int) PointEntry::query()->where('user_id', $this->customer->getKey())->where('status', PointEntryStatus::Pending)->sum('points');

        LoyaltyAccount::query()->create([
            'user_id' => $this->customer->getKey(),
            'tier' => LoyaltyTier::Silver,
            'tier_valid_until' => '2027-12-31',
            'spend_12m' => 524000,
            'balance_available' => $available,
            'balance_pending' => $pending,
        ]);
    }

    /**
     * One earning per order line (idempotent by line): points on the line's
     * share of the paid product amount at Gümüş's rate, rounded down.
     *
     * @param  list<string>  $cancelled  product slugs whose line is under return
     */
    private function orderEarnings(string $number, PointEntryStatus $status, string $availableAt, array $cancelled = []): void
    {
        $order = $this->orders[$number];
        $base = $order->pointsBase();
        $subtotal = max(1, $order->subtotal);

        foreach ($order->items()->with('product')->get() as $item) {
            $share = intdiv($base * $item->line_total, $subtotal);
            $points = (int) floor($share * $order->points_rate / 1000);
            $isCancelled = in_array($item->product?->translate('slug', 'tr'), $cancelled, true);
            $lineStatus = $isCancelled ? PointEntryStatus::Cancelled : $status;
            $available = $lineStatus === PointEntryStatus::Available;

            $this->pointEntry(PointEntryType::EarnOrder, $lineStatus, $points, $available ? $points : 0,
                $order->delivered_at->toDateString(),
                $available ? CarbonImmutable::parse($availableAt)->addMonths((int) config('loyalty.expiry_months'))->toDateString() : null,
                [
                    'order_id' => $order->getKey(),
                    'order_line_id' => $item->getKey(),
                    'available_at' => $availableAt,
                ]);
        }
    }

    /** @param  array<string, mixed>  $extra */
    private function pointEntry(PointEntryType $type, PointEntryStatus $status, int $points, int $remaining, string $date, ?string $expires, array $extra = []): PointEntry
    {
        return PointEntry::query()->create([
            'user_id' => $this->customer->getKey(),
            'type' => $type,
            'status' => $status,
            'points' => $points,
            'remaining' => $remaining,
            'expires_at' => $expires !== null ? $expires.' 23:59:59' : null,
            'available_at' => $extra['available_at'] ?? ($status === PointEntryStatus::Pending ? null : $date),
            'created_at' => $date.' 12:00:00',
        ] + $extra);
    }

    private function seedReferrals(): void
    {
        $rows = [
            ['Deniz Y.', ReferralStatus::Rewarded, '2026-10-28', '2026-11-07', '2026-11-10', '2026-11-24'],
            ['Zeynep K.', ReferralStatus::Pending, '2026-12-01', '2026-12-09', '2026-12-12', null],
            ['Mert A.', ReferralStatus::Opened, '2026-12-10', null, null, null],
        ];

        foreach ($rows as [$name, $status, $opened, $ordered, $delivered, $rewarded]) {
            $this->customer->referrals()->create([
                'referred_name' => $name,
                'status' => $status,
                'points' => $ordered !== null ? (int) config('loyalty.referral') : 0,
                'opened_at' => $opened,
                'ordered_at' => $ordered,
                'delivered_at' => $delivered,
                'rewarded_at' => $rewarded,
            ]);
        }
    }

    /** data.py › WISHLIST, shared since 12 Aralık and opened three times. */
    private function seedWishlist(): void
    {
        $wishlist = Wishlist::query()->create([
            'user_id' => $this->customer->getKey(),
            'share_token' => '7k2m9q',
            'shared_at' => '2026-12-12 19:00',
            'share_opened' => 3,
        ]);

        $items = [
            ['amber-ve-sedir', '220 g', '2026-12-14', 125000],
            ['kesif-seti', null, '2026-12-10', 149000],
            ['sicak-amber', '200 ml', '2026-12-02', 119000],
            ['beyaz-kil', '450 g', '2026-11-20', 215000],
            ['kuru-gul', '200 ml', '2026-11-12', 149000],
            ['sabun-cicegi', '100 ml', '2026-10-25', 89000],
        ];

        foreach ($items as [$slug, $size, $added, $price]) {
            $variant = $this->variant($slug, $size);

            $wishlist->items()->create([
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->getKey(),
                'added_price' => $price,
                'created_at' => $added.' 20:00:00',
            ]);
        }
    }

    private function seedStockAlerts(): void
    {
        $alerts = [
            ['beyaz-kil', '450 g', null, '2026-11-20', '2026-12-15 10:00'],
            ['ilk-kar', null, null, '2026-12-15', null],
            ['sabun-cicegi', '100 ml', 'beyaz-ada-cayi', '2026-10-25', null],
        ];

        foreach ($alerts as [$slug, $size, $alternative, $created, $notified]) {
            $variant = $this->variant($slug, $size);

            StockAlert::query()->forceCreate([
                'email' => $this->customer->email,
                'user_id' => $this->customer->getKey(),
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->getKey(),
                'alternative_product_id' => $alternative !== null ? $this->product($alternative)->getKey() : null,
                'locale' => 'tr',
                'notified_at' => $notified,
                'created_at' => $created.' 21:00:00',
                'updated_at' => $notified ?? $created.' 21:00:00',
            ]);
        }
    }

    /** Personal days, the important days left on (data.py › OCCASIONS default_on) and a refill reminder. */
    private function seedReminders(): void
    {
        $personal = [
            ['Annemin Doğum Günü', 'Annem', '2027-03-12', true, 7],
            ['Evlilik Yıl Dönümü', null, '2027-06-24', true, 14],
            ['Yeni Ev Hediyesi: Deniz', 'Deniz', '2027-02-08', false, 7],
        ];

        foreach ($personal as [$title, $recipient, $date, $yearly, $daysBefore]) {
            $this->customer->reminders()->create([
                'kind' => 'personal',
                'title' => $title,
                'recipient' => $recipient,
                'remind_on' => $date,
                'repeats_yearly' => $yearly,
                'days_before' => $daysBefore,
                'is_active' => true,
            ]);
        }

        foreach (Occasion::query()->where('default_on', true)->orderBy('sort')->get() as $occasion) {
            $this->customer->reminders()->firstOrCreate([
                'kind' => 'occasion',
                'occasion_id' => $occasion->getKey(),
            ], [
                'remind_on' => $occasion->next_date,
                'repeats_yearly' => true,
                'days_before' => 7,
                'is_active' => true,
            ]);
        }

        $this->customer->reminders()->create([
            'kind' => 'refill',
            'product_id' => $this->product('beyaz-ada-cayi')->getKey(),
            'remind_on' => '2026-12-25',
            'repeats_yearly' => false,
            'days_before' => 3,
            'is_active' => true,
        ]);
    }

    /**
     * Counters at the design system's highest numbers, so the next record
     * continues after them (ORD-2026-000323 is the last order it shows).
     */
    private function reserveRecordNumbers(): void
    {
        foreach ([
            'ORD-2026-000323', 'IAD-2026-000046', 'ABN-2026-000014', 'HF-2026-000012', 'TLP-2026-000184',
            'KRM-2026-000012', 'KVKK-2026-000027', 'MUS-000123',
        ] as $number) {
            RecordNumber::reserve($number);
        }
    }

    private function product(string $slug): Product
    {
        return $this->products[$slug] ??= Product::query()->whereSlug($slug, 'tr')->with('variants')->firstOrFail();
    }

    /** A product's variant by its Turkish name ("220 g"), else its default. */
    private function variant(string $slug, ?string $size = null): ProductVariant
    {
        $product = $this->product($slug);
        $variant = $size !== null
            ? $product->variants->first(fn (ProductVariant $variant): bool => $variant->translate('name', 'tr') === $size)
            : $product->defaultVariant();

        $variant ??= $product->variants->firstOrFail();
        $variant->setRelation('product', $product);

        return $variant;
    }
}
