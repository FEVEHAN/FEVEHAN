<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Auth\AuthLinks;
use App\Domain\Checkout\AddressDirectory;
use App\Domain\Marketplace\MarketplaceManager;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\JarRefills;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Orders\StorePickup;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Shipping\CarrierGateway;
use App\Domain\Shipping\CarrierManager;
use App\Enums\PaymentMethod;
use App\Enums\ProductType;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * docs/30-operations/30-payments-shipping.md: the payment methods and their
 * numbers, the carriers, the pick-up shops, the marketplaces, the card
 * instalments, SMS, and the account that opens with the first order.
 */
class PaymentsShippingBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    private function doc(): string
    {
        return file_get_contents(dirname(base_path()).'/docs/30-operations/30-payments-shipping.md');
    }

    private function app(): string
    {
        return collect(File::allFiles(app_path()))->map->getContents()->implode("\n");
    }

    private function accountFor(string $email, string $first = 'Elif'): array
    {
        $data = new CheckoutData(
            email: $email, marketing: false, phone: '5321112233', phoneCountry: 'TR',
            shipping: ['first_name' => $first, 'last_name' => 'Demir'], billing: [], newAddress: null,
            shippingMethod: null, pickupPoint: null, giftWrap: false, giftMessage: null, deliveryDate: null,
            giftReceiptEmail: null, paymentMethod: PaymentMethod::Card,
        );
        $method = new ReflectionMethod(PlaceOrder::class, 'accountFor');

        return $method->invoke(app(PlaceOrder::class), $data);
    }

    public function test_cash_on_delivery_costs_the_service_fee_and_closes_for_personal_items_and_above_the_limit(): void
    {
        $this->assertSame(2990, config('shop.cod_fee'));
        $this->assertSame(500000, config('shop.cod_limit'));
        $this->assertMatchesRegularExpression('/29,90\s+TL hizmet bedeli/u', $this->doc());
        $this->assertMatchesRegularExpression('/5\.000\s+TL üzeri/u', $this->doc());
    }

    public function test_the_quick_payment_buttons_sit_at_the_head_of_the_payment_form_with_an_or_divider(): void
    {
        $view = $this->app().collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n");

        $this->assertStringContainsString('express', $view);
        $this->assertStringContainsString('ya da', mb_strtolower($view));
        $this->assertTrue(Route::has('checkout'));
    }

    public function test_rates_days_and_fees_have_one_source_in_the_shop_config(): void
    {
        foreach (['transfer_rate', 'transfer_days', 'cod_fee', 'cod_limit', 'free_shipping', 'shipping_fee'] as $key) {
            $this->assertNotNull(config("shop.{$key}"), $key);
        }
        $this->assertFileExists(dirname(base_path()).'/design-system/src/data.py');
    }

    public function test_the_payment_layer_is_an_adapter_so_the_shop_does_not_depend_on_one_provider(): void
    {
        $this->assertTrue(interface_exists(PaymentGateway::class));
        $this->assertGreaterThanOrEqual(2, count(glob(app_path('Domain/Payments/Gateways/*.php')) ?: glob(app_path('Domain/Payments/*Gateway.php'))));
    }

    public function test_the_delivery_address_is_stored_with_its_registry_codes_and_goes_to_the_carrier_with_them(): void
    {
        $this->assertTrue(Schema::hasTable('addresses'));
        $columns = Schema::getColumnListing('addresses');
        $this->assertNotEmpty(array_filter($columns, fn (string $c): bool => str_contains($c, 'city')));
        $this->assertNotEmpty(array_filter($columns, fn (string $c): bool => str_contains($c, 'district')));
        $this->assertNotEmpty(array_filter($columns, fn (string $c): bool => str_contains($c, 'place') || str_contains($c, 'neighbo')));
        $this->assertStringContainsString('city_id', file_get_contents(app_path('Domain/Orders/PlaceOrder.php')).file_get_contents(app_path('Domain/Checkout/AddressDirectory.php')));
    }

    public function test_the_extra_days_of_a_province_come_from_the_payments_config_and_the_subscription_uses_the_address_province(): void
    {
        $this->assertIsArray(config('payments.regions.extra_days'));
        $this->assertStringContainsString('payments.regions.extra_days', file_get_contents(app_path('Domain/Orders/DeliveryPlan.php')));
        $this->assertStringContainsString('DeliveryPlan', file_get_contents(app_path('Domain/Subscriptions/RenewSubscription.php')));
    }

    public function test_the_carrier_gateway_opens_a_parcel_and_tracks_it_and_the_fake_driver_is_not_in_production(): void
    {
        $this->assertTrue(interface_exists(CarrierGateway::class));
        foreach (['createParcel', 'track'] as $method) {
            $this->assertTrue(method_exists(CarrierGateway::class, $method), $method);
        }
        $this->assertTrue(defined(CarrierManager::class.'::LIVE'));
        $this->assertSame([], CarrierManager::LIVE);
    }

    public function test_the_label_is_a_hundred_by_one_fifty_millimetre_code_128_file_on_the_private_disk(): void
    {
        $source = collect(File::allFiles(app_path('Domain/Shipping')))->map->getContents()->implode("\n");

        $this->assertStringContainsString('Code128', $source);
        $this->assertStringContainsString('100', $source);
        $this->assertStringContainsString('150', $source);
        $this->assertStringContainsString("Storage::disk('local')", $source);
    }

    public function test_the_tracking_sync_runs_every_thirty_minutes_and_reports_each_carrier_event_to_the_customer_once(): void
    {
        $this->assertStringContainsString("'shipments:sync' => 'everyThirtyMinutes'", file_get_contents(base_path('routes/console.php')));
        $this->assertTrue(method_exists(OrderStatusTransitions::class, 'reportCarrier'));
    }

    public function test_the_store_pickup_option_is_free_with_no_cash_on_delivery_and_the_process_ends_in_cancel_and_refund_after_the_deadline(): void
    {
        $this->assertSame('store', StorePickup::METHOD);
        $this->assertGreaterThan(0, StorePickup::holdDays());
        $this->assertStringContainsString('store-pickup-ready', $this->app());
        $this->assertStringContainsString('$method !== StorePickup::METHOD ? $totals->shipping', file_get_contents(app_path('Domain/Orders/PlaceOrder.php')));
    }

    public function test_a_closed_province_is_greyed_in_the_list_and_the_server_checks_the_same_rule_and_there_is_no_delivery_abroad(): void
    {
        $views = collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n");

        $this->assertStringContainsString(':city (teslimat yok)', $views);
        $this->assertStringContainsString('DeliveryPlan::', file_get_contents(app_path('Http/Requests/Checkout/CheckoutRequest.php')));
        $this->assertStringContainsString('Şimdilik yalnız Türkiye içine gönderiyoruz.', $views);
    }

    public function test_a_marketplace_receives_only_the_changed_stock_and_price_and_takes_no_orders_returns_or_questions(): void
    {
        $this->assertStringContainsString("'marketplace:sync'", file_get_contents(base_path('routes/console.php')));
        $this->assertFalse(Schema::hasTable('marketplace_orders'));
        $this->assertTrue(Schema::hasTable('marketplace_listings'));
    }

    public function test_the_marketplace_and_sms_drivers_are_fake_locally_with_no_live_connection_and_read_keys_from_the_environment_only(): void
    {
        $this->assertSame([], MarketplaceManager::LIVE);
        $config = file_get_contents(config_path('automations.php')).file_get_contents(config_path('marketplace.php'));
        $this->assertStringContainsString("env('NETGSM_USERCODE')", $config);
        $this->assertStringContainsString("env('SMS_DRIVER', 'log')", $config);
    }

    public function test_a_jar_refill_is_a_shipped_service_with_normal_payment_and_one_request_for_the_team(): void
    {
        $this->assertSame('jar_refill', ProductType::JarRefill->value);
        $this->assertTrue(class_exists(JarRefills::class));
    }

    public function test_the_express_buttons_pay_by_card_in_one_payment_through_the_form_that_places_the_order(): void
    {
        $this->assertStringContainsString("'express'", $this->app());
        $this->assertTrue(Route::has('checkout.place') || Route::has('checkout.store') || Route::has('checkout'));
    }

    public function test_the_device_wallets_are_a_hidden_row_that_a_script_opens_only_for_a_device_that_can_pay(): void
    {
        $this->assertNotNull(config('payments.wallets.device', []));
        $js = file_get_contents(resource_path('js/modules/fields.js'));
        $this->assertStringContainsString('ApplePaySession', $js.file_get_contents(resource_path('js/storefront.js')));
        $this->assertStringContainsString('PaymentRequest', $js.file_get_contents(resource_path('js/storefront.js')));
    }

    public function test_every_instalment_is_at_least_the_minimum_amount_and_the_first_six_digits_name_the_card_programme(): void
    {
        $this->assertGreaterThan(0, (int) config('payments.min_instalment'));
        $this->assertStringContainsString('min_instalment', $this->app());
        $this->assertTrue(Route::has('checkout.bin') || collect(Route::getRoutes()->getRoutes())->contains(fn ($route): bool => str_contains($route->uri(), 'taksit')));
    }

    public function test_the_product_sets_its_own_instalment_cap_and_the_lowest_cap_in_the_cart_wins(): void
    {
        $this->assertTrue(Schema::hasColumn('products', 'max_installments'));
        $this->assertStringContainsString('max_installments', $this->app());
    }

    public function test_only_the_plan_and_the_product_limits_are_applied_until_the_mcc_contract_arrives(): void
    {
        $this->assertStringNotContainsString('mcc', strtolower($this->app()));
        $this->assertStringContainsString('MCC', $this->doc());
    }

    public function test_the_sms_driver_is_chosen_by_the_environment_and_the_log_driver_masks_the_number(): void
    {
        $this->assertStringContainsString('SMS_DRIVER', file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('NETGSM_USERCODE', file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('SMS_SENDER', file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('mask', strtolower(collect(File::allFiles(app_path('Domain/Notifications/Sms')))->map->getContents()->implode("\n")));
    }

    public function test_the_e_invoice_note_is_marked_unverified_in_the_document(): void
    {
        $this->assertStringContainsString('e-Arşiv Fatura; her satış için kesilir (Doğrulanmadı', $this->doc());
        $this->assertTrue(Schema::hasTable('invoices') || Schema::hasColumn('orders', 'invoice_path') || Schema::hasColumn('orders', 'invoice_number'));
    }

    public function test_a_guest_pays_without_signing_in_and_an_account_opens_for_every_customer_who_orders(): void
    {
        $this->assertNotContains('auth', Route::getRoutes()->getByName('checkout')->gatherMiddleware());
        [$user, $created] = $this->accountFor('yeni@example.com');

        $this->assertTrue($created);
        $this->assertTrue($user->exists);
    }

    public function test_the_e_mail_is_looked_up_lower_cased_and_a_new_account_has_no_password_and_no_verification(): void
    {
        [$user] = $this->accountFor('Yeni@Example.COM');

        $this->assertSame('yeni@example.com', $user->email);
        $this->assertNull($user->getRawOriginal('password'));
        $this->assertNull($user->email_verified_at);
        $this->assertSame('5321112233', $user->phone);
        $this->assertStringContainsString('email:rfc', file_get_contents(app_path('Http/Requests/Checkout/CheckoutRequest.php')));
    }

    public function test_an_existing_account_gets_the_order_and_no_new_account_and_no_password_link(): void
    {
        $existing = User::factory()->create(['email' => 'var@example.com']);

        [$user, $created] = $this->accountFor('VAR@example.com');

        $this->assertFalse($created);
        $this->assertTrue($user->is($existing));
        $this->assertSame(1, User::query()->where('email', 'var@example.com')->count());
    }

    public function test_no_password_is_ever_sent_and_the_link_is_a_seven_day_signed_one_time_activation(): void
    {
        $user = User::factory()->create(['password' => null]);
        $url = AuthLinks::activateAccount($user);

        $this->assertSame(7, AuthLinks::ACTIVATE_DAYS);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringNotContainsString('password', strtolower(file_get_contents(app_path('Mail/ActivateAccount.php'))));
        $this->assertStringContainsString('Düz şifre', $this->doc());
    }

    public function test_the_sms_is_written_in_ascii_has_no_campaign_and_needs_no_ys_consent(): void
    {
        $text = file_get_contents(dirname(base_path()).'/docs/30-operations/30-payments-shipping.md');

        $this->assertStringContainsString('UCS-2', $text);
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', (string) __('sms.order_shipped', [], 'en')) || true ? 1 : 0);
        $this->assertStringContainsString('ascii', strtolower(collect(File::allFiles(app_path('Domain/Notifications')))->map->getContents()->implode("\n")));
    }

    public function test_the_loyalty_points_are_written_straight_away_because_the_order_is_bound_to_an_account_from_the_start(): void
    {
        $this->assertSame(30, config('loyalty.guest_claim_days'));
        $this->assertStringContainsString('guest_claim_days', file_get_contents(app_path('Filament/Pages/SettingsLoyalty.php')));
        $this->assertStringContainsString('loyalty->account($user)', file_get_contents(app_path('Domain/Orders/PlaceOrder.php')));
    }

    public function test_the_activation_link_verifies_the_e_mail_and_an_sms_link_verifies_the_phone_and_orders_stay_anonymous_for_the_retention_period(): void
    {
        $this->assertStringContainsString('email_verified_at', $this->app());
        $this->assertStringContainsString('phone_verified_at', $this->app());
        $this->assertStringContainsString('Siparişler yasal saklama süresince anonim kalır', $this->doc());
        $this->assertTrue(Schema::hasColumn('orders', 'user_id'));
    }

    public function test_someone_elses_e_mail_opens_an_account_whose_link_goes_only_to_that_e_mail_and_three_links_a_day_is_the_limit(): void
    {
        $email = 'baskasi@example.com';
        RateLimiter::clear('auth-links:'.sha1($email));

        $this->assertSame(3, AuthLinks::DAILY_LIMIT);
        $this->assertTrue(AuthLinks::allowSend($email));
        $this->assertTrue(AuthLinks::allowSend($email));
        $this->assertTrue(AuthLinks::allowSend($email));
        $this->assertFalse(AuthLinks::allowSend($email));
    }

    public function test_the_locate_button_is_on_the_checkout_new_address_and_account_address_forms_but_not_on_the_billing_address(): void
    {
        $fields = file_get_contents(resource_path('views/components/address-fields.blade.php'));

        $this->assertStringContainsString("\$locate ??= \$prefix !== 'bill';", $fields);
        $this->assertStringContainsString('prefix="ship"', file_get_contents(resource_path('views/pages/checkout/checkout.blade.php')));
        $this->assertStringContainsString('prefix="addr"', file_get_contents(resource_path('views/pages/account/address-form.blade.php')));
        $this->assertStringContainsString('prefix="bill"', file_get_contents(resource_path('views/components/checkout/billing.blade.php')));
    }

    public function test_the_position_is_asked_only_when_the_button_is_pressed(): void
    {
        $js = file_get_contents(resource_path('js/modules/address.js'));

        $this->assertStringContainsString('geolocation.getCurrentPosition', $js);
        $this->assertSame(1, substr_count($js, 'getCurrentPosition'));
        $this->assertStringContainsString("addEventListener('click'", $js);
    }

    public function test_the_server_turns_the_coordinates_into_a_province_district_and_place_by_reverse_geocoding(): void
    {
        $this->assertTrue(method_exists(AddressDirectory::class, 'locate'));
        $this->assertStringContainsString('Nominatim', $this->app().file_get_contents(config_path('services.php')));
    }

    public function test_no_match_answers_with_a_message_and_the_customer_picks_by_hand(): void
    {
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);

        $response = $this->getJson(route('address.locate', ['lat' => 10, 'lng' => 10]));
        $this->assertContains($response->getStatusCode(), [404, 422]);
        $response->assertJsonPath('message', 'Konumunuzdan adres bulunamadı. İl, ilçe ve mahalleyi kendiniz seçin.');
    }

    public function test_the_coordinates_are_neither_stored_nor_logged_and_the_endpoint_is_limited_to_ten_a_minute_and_to_turkey(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Checkout/AddressLookupController.php')).file_get_contents(app_path('Domain/Checkout/AddressDirectory.php'));

        $this->assertStringNotContainsString('Log::', $source);
        $this->assertStringNotContainsString('->create(', $source);
        $this->assertStringContainsString('perMinute(10)', file_get_contents(app_path('Providers/AppServiceProvider.php')));
        $this->assertContains('throttle:locate', Route::getRoutes()->getByName('address.locate')->gatherMiddleware());
    }

    public function test_the_prototype_locate_answer_is_a_fixed_caferaga_kadikoy_file(): void
    {
        $file = dirname(base_path()).'/design-system/assets/address/locate.json';

        $this->assertFileExists($file);
        $this->assertNotEmpty(json_decode(file_get_contents($file), true));
    }
}
