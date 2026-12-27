<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Orders\OrderReservations;
use App\Domain\Orders\PlaceOrder;
use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Events\CouponAssigned;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Resources\Coupons\Pages\ViewCoupon;
use App\Filament\Resources\Coupons\RelationManagers\RedemptionsRelationManager;
use App\Filament\Resources\Coupons\Schemas\CouponInfolist;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/coupons.md */
class CouponsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    /** @return array<string, mixed> */
    private function valid(array $over = []): array
    {
        return $over + ['code' => 'YENI10', 'type' => CouponType::Percent, 'value' => 10, 'source' => CouponSource::Campaign];
    }

    public function test_navigation_and_pages_follow_the_blueprint(): void
    {
        $this->assertSame(2, (new \ReflectionClass(CouponResource::class))->getProperty('navigationSort')->getValue());
        $this->assertSame('Pazarlama', CouponResource::getNavigationGroup());
        $this->assertSame(['index', 'create', 'view', 'edit'], array_keys(CouponResource::getPages()));
    }

    public function test_the_code_is_required_up_to_forty_letters_digits_and_dashes_and_saved_in_capitals(): void
    {
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['code' => '']))->call('create')->assertHasFormErrors(['code' => 'required']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['code' => str_repeat('A', 41)]))->call('create')->assertHasFormErrors(['code' => 'max']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['code' => 'KIS 15!']))->call('create')->assertHasFormErrors(['code' => 'regex']);

        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['code' => 'kis-15']))->call('create')->assertHasNoFormErrors();
        $this->assertTrue(Coupon::query()->where('code', 'KIS-15')->exists());
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['code' => 'Kis-15']))->call('create')->assertHasFormErrors(['code']);
    }

    public function test_the_value_the_dates_and_the_limits_are_checked(): void
    {
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['value' => 0]))->call('create')->assertHasFormErrors(['value']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['value' => 101]))->call('create')->assertHasFormErrors(['value']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['type' => CouponType::Amount, 'value' => 0]))->call('create')->assertHasFormErrors(['value']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['starts_at' => now()->addDays(5), 'expires_at' => now()->addDay()]))->call('create')->assertHasFormErrors(['expires_at']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['usage_limit' => 0]))->call('create')->assertHasFormErrors(['usage_limit']);
        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['per_user_limit' => 0]))->call('create')->assertHasFormErrors(['per_user_limit']);
    }

    public function test_the_used_count_is_not_on_the_form_and_the_customer_is_locked_on_edit(): void
    {
        $customer = User::factory()->create();
        $coupon = Coupon::factory()->forUser($customer)->create();

        $page = Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()]);
        $page->assertFormFieldDoesNotExist('used_count');
        $this->assertTrue($this->formField($page, 'user_id')->isDisabled());
    }

    public function test_the_list_has_the_documented_columns_and_filters(): void
    {
        $this->assertListHas(ListCoupons::class, columns: ['code', 'type', 'value', 'source', 'used_count', 'starts_at', 'expires_at', 'user.full_name'], filters: ['type', 'source', 'is_active', 'expired', 'user_id'], rowActions: ['view', 'edit', 'assign', 'toggle', 'duplicate']);
    }

    public function test_assign_is_offered_only_on_a_general_coupon_and_toggle_flips_the_state(): void
    {
        $general = Coupon::factory()->create(['is_active' => true]);
        $personal = Coupon::factory()->forUser()->create();

        Livewire::test(ListCoupons::class)->assertTableActionVisible('assign', $general)->assertTableActionHidden('assign', $personal);

        Livewire::test(ListCoupons::class)->callAction(TestAction::make('toggle')->table($general));
        $this->assertFalse($general->fresh()->is_active);
        Livewire::test(ListCoupons::class)->callAction(TestAction::make('toggle')->table($general));
        $this->assertTrue($general->fresh()->is_active);
    }

    /** Model (satır 7). */
    public function test_the_model_keeps_the_documented_fields_and_the_redemption_fields(): void
    {
        foreach (['code', 'type', 'value', 'min_basket', 'max_discount', 'product_types', 'starts_at', 'expires_at', 'usage_limit', 'per_user_limit', 'used_count', 'single_use', 'user_id', 'order_id', 'source', 'source_label', 'description', 'is_active'] as $column) {
            $this->assertTrue(Schema::hasColumn('coupons', $column), $column);
        }
        $this->assertFalse(Schema::hasColumn('coupons', 'is_combinable'));
        foreach (['coupon_id', 'order_id', 'user_id', 'amount', 'reverted_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('coupon_redemptions', $column), $column);
        }
        $this->assertSame(['percent', 'amount', 'free_shipping'], array_map(fn ($c) => $c->value, CouponType::cases()));
        $coupon = Coupon::factory()->create(['code' => 'kucuk-harf']);
        $this->assertSame('KUCUK-HARF', $coupon->fresh()->code);
        $this->assertTrue($coupon->redemptions()->getRelated() instanceof CouponRedemption);
    }

    /** Görüntüleme: Kupon ve Koşullar (satır 16). */
    public function test_the_view_page_shows_the_coupon_and_its_conditions(): void
    {
        $customer = User::factory()->create(['first_name' => 'Deniz', 'last_name' => 'Kaya']);
        $coupon = Coupon::factory()->forUser($customer)->create(['code' => 'GORUN10', 'type' => CouponType::Percent, 'value' => 15, 'min_basket' => 50000, 'max_discount' => 20000, 'usage_limit' => 100, 'per_user_limit' => 2, 'single_use' => true, 'product_types' => null]);

        $this->assertSame('%15', CouponResource::valueText($coupon));
        $this->assertSame(money(30000), CouponResource::valueText(Coupon::factory()->amount(30000)->make()));
        $this->assertSame('Ücretsiz Kargo', CouponResource::valueText(Coupon::factory()->freeShipping()->make()));

        $this->get(CouponResource::getUrl('view', ['record' => $coupon]))->assertOk()
            ->assertSeeText('GORUN10')->assertSeeText('Tüm ürünler')->assertSeeText('Deniz Kaya')->assertSeeText($customer->customer_number)
            ->assertSeeText('Kupon')->assertSeeText('Koşullar')->assertSeeText('Kullanım Raporu')
            ->assertSeeText('En Az Sepet')->assertSeeText('En Çok İndirim')->assertSeeText('Geçerli Ürün Türleri')->assertSeeText('Başlangıç')->assertSeeText('Bitiş')
            ->assertSeeText('Toplam Kullanım Sınırı')->assertSeeText('Kişi Başı Sınır')->assertSeeText('Tek Kullanımlık')->assertDontSeeText('Başka Kuponla Birleşir')->assertSeeText('Kişiye Özel');
    }

    public function test_the_usage_report_counts_unreverted_uses_and_leaves_out_cancelled_and_unpaid_orders(): void
    {
        $coupon = Coupon::factory()->create();
        $paid = Order::factory()->create(['grand_total' => 100000]);
        $cancelled = Order::factory()->cancelled()->create(['grand_total' => 50000]);
        $unpaid = Order::factory()->pendingPayment()->create(['grand_total' => 70000]);
        $revertedOrder = Order::factory()->create(['grand_total' => 99000]);
        foreach ([[$paid, 10000, null], [$cancelled, 5000, null], [$unpaid, 7000, null], [$revertedOrder, 3000, now()]] as [$order, $amount, $reverted]) {
            CouponRedemption::factory()->for($coupon)->create(['order_id' => $order->getKey(), 'amount' => $amount, 'reverted_at' => $reverted]);
        }

        $report = \Closure::bind(fn () => static::report($coupon), null, CouponInfolist::class)();
        $this->assertSame(3, $report['uses']);
        $this->assertSame(22000, $report['discount']);
        $this->assertSame(100000, $report['revenue']);
    }

    public function test_the_usages_relation_manager_is_read_only_and_lists_newest_first(): void
    {
        $coupon = Coupon::factory()->create();
        $old = CouponRedemption::factory()->for($coupon)->create(['created_at' => now()->subDays(3)]);
        $new = CouponRedemption::factory()->for($coupon)->create(['reverted_at' => now()]);

        $manager = Livewire::test(RedemptionsRelationManager::class, ['ownerRecord' => $coupon, 'pageClass' => ViewCoupon::class]);
        $manager->assertCanSeeTableRecords([$new, $old], inOrder: true)->assertTableColumnExists('order.number')->assertTableColumnExists('amount');
        $this->assertTrue(Livewire::test(RedemptionsRelationManager::class, ['ownerRecord' => $coupon, 'pageClass' => ViewCoupon::class])->instance()->isReadOnly());
    }

    /** Form: Kupon bölümü (satır 22). */
    public function test_the_value_field_follows_the_type_and_the_cap_is_for_percent_only(): void
    {
        $page = Livewire::test(CreateCoupon::class)->fillForm(['type' => CouponType::Percent]);
        $this->assertSame('İndirim Oranı', $this->formField($page, 'value')->getLabel());
        $this->assertSame('%', $this->formField($page, 'value')->getPrefixLabel());
        $this->assertTrue($this->formField($page, 'max_discount')->isVisible());

        $page->fillForm(['type' => CouponType::Amount]);
        $this->assertSame('İndirim Tutarı', $this->formField($page, 'value')->getLabel());
        $this->assertSame('TL', $this->formField($page, 'value')->getSuffixLabel());
        $page->assertFormFieldIsHidden('max_discount');

        $page->fillForm(['type' => CouponType::FreeShipping]);
        $page->assertFormFieldIsHidden('value');
    }

    public function test_the_source_defaults_to_campaign_and_the_translated_texts_are_optional(): void
    {
        $page = Livewire::test(CreateCoupon::class);
        $this->assertSame(CouponSource::Campaign, $this->formField($page, 'source')->getState());
        $page->fillForm($this->valid(['code' => 'CEVIRISIZ']))->call('create')->assertHasNoFormErrors();
        $coupon = Coupon::query()->where('code', 'CEVIRISIZ')->sole();
        $this->assertEmpty($coupon->translate('description', 'en', false));

        Livewire::test(CreateCoupon::class)->fillForm($this->valid(['code' => 'CEVIRILI', 'source_label' => ['tr' => 'Bahar', 'en' => 'Spring'], 'description' => ['tr' => 'Açıklama', 'en' => 'Text']]))->call('create')->assertHasNoFormErrors();
        $this->assertSame('Spring', Coupon::query()->where('code', 'CEVIRILI')->sole()->translate('source_label', 'en', false));
    }

    /** Form: Koşullar ve Kişiye Özel (satır 24, 26). */
    public function test_the_conditions_default_to_no_minimum_and_all_products_and_exclude_gift_cards(): void
    {
        $page = Livewire::test(CreateCoupon::class);
        $this->assertSame(0, (int) $this->formField($page, 'min_basket')->getState());
        $options = $this->formField($page, 'product_types')->getOptions();
        $this->assertNotEmpty($options);
        $this->assertArrayNotHasKey(ProductType::GiftCard->value, $options);
        $this->assertSame('Tüm ürünler', $this->formField($page, 'product_types')->getPlaceholder());

        $page->fillForm($this->valid(['code' => 'TUMURUN']))->call('create');
        $this->assertNull(Coupon::query()->where('code', 'TUMURUN')->sole()->product_types);
    }

    public function test_the_customer_picker_finds_customers_by_name_email_or_number_and_never_staff(): void
    {
        $customer = User::factory()->create(['first_name' => 'Zeynep', 'last_name' => 'Arslan', 'email' => 'zeynep@example.com']);
        $staff = User::factory()->admin()->create(['first_name' => 'Zeyno', 'email' => 'zeyno@example.com']);

        $field = $this->formField(Livewire::test(CreateCoupon::class), 'user_id');
        $this->assertTrue($field->isSearchable());
        foreach (['Zeyn', 'zeynep@example', strtolower($customer->customer_number)] as $term) {
            $this->assertArrayHasKey($customer->getKey(), $field->getSearchResults($term), $term);
        }
        $this->assertArrayNotHasKey($staff->getKey(), $field->getSearchResults('Zeyno'));
        $this->assertStringContainsString($customer->customer_number, $field->getSearchResults('Zeynep')[$customer->getKey()]);
    }

    /** used_count formda yok; kullanımla artar, iptalle azalır (satır 28). */
    public function test_the_count_rises_with_a_use_and_falls_with_a_cancellation(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'SAYAC10']);
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create();

        $redeem = \Closure::bind(fn () => $this->redeemCoupon($order, 'SAYAC10', 5000, $user), app(PlaceOrder::class), PlaceOrder::class);
        $redeem();
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertSame(1, $coupon->redemptions()->whereNull('reverted_at')->count());

        app(OrderReservations::class)->release($order);
        $this->assertSame(0, $coupon->fresh()->used_count);
        $this->assertSame(0, $coupon->redemptions()->whereNull('reverted_at')->count());
    }

    /** Tablo (satır 32). */
    public function test_the_table_shows_the_use_as_taken_over_limit_with_an_infinity_for_no_limit(): void
    {
        $limited = Coupon::factory()->create(['used_count' => 3, 'usage_limit' => 100]);
        $free = Coupon::factory()->create(['used_count' => 3, 'usage_limit' => null]);

        Livewire::test(ListCoupons::class)->assertTableColumnFormattedStateSet('used_count', '3 / 100', $limited)->assertTableColumnFormattedStateSet('used_count', '3 / ∞', $free)
            ->assertTableColumnExists('code', fn ($column) => $column->record($limited)->isCopyable($limited->code) && $column->isSearchable())
            ->assertTableColumnExists('used_count', fn ($column) => $column->isSortable() && $column->getAlignment() !== null);
    }

    public function test_the_default_order_is_newest_first_and_a_past_end_date_is_red(): void
    {
        $old = Coupon::factory()->create(['created_at' => now()->subDays(5), 'expires_at' => now()->subDay()]);
        $new = Coupon::factory()->create(['created_at' => now()]);

        Livewire::test(ListCoupons::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
        $this->assertTrue($old->is_expired);
        $this->assertFalse($new->is_expired);
    }

    /** Kişiye Tanımla (satır 40). */
    public function test_assign_makes_a_personal_copy_with_the_same_terms_and_leaves_the_public_coupon_unbound(): void
    {
        Event::fake([CouponAssigned::class]);
        $public = Coupon::factory()->create(['code' => 'GENEL20', 'value' => 20, 'min_basket' => 30000, 'max_discount' => 9000]);
        $customer = User::factory()->create();

        Livewire::test(ListCoupons::class)->callAction(TestAction::make('assign')->table($public), ['user_id' => $customer->getKey()]);

        $copy = Coupon::query()->where('user_id', $customer->getKey())->sole();
        $this->assertMatchesRegularExpression('/^GENEL20-[A-Z0-9]{4}$/', $copy->code);
        $this->assertSame(CouponSource::Manual, $copy->source);
        $this->assertSame([20, 30000, 9000], [$copy->value, $copy->min_basket, $copy->max_discount]);
        $this->assertNull($public->fresh()->user_id);
        Event::assertDispatched(CouponAssigned::class);
    }

    /** Eylemler: Sil (satır 43). */
    public function test_delete_needs_no_use_and_no_redemption_record(): void
    {
        $clean = Coupon::factory()->create();
        $counted = Coupon::factory()->create(['used_count' => 1]);
        $recorded = Coupon::factory()->create();
        CouponRedemption::factory()->for($recorded)->create(['reverted_at' => now()]);

        $this->assertTrue(CouponResource::canDelete($clean));
        $this->assertFalse(CouponResource::canDelete($counted));
        $this->assertFalse(CouponResource::canDelete($recorded));
        $this->actingAsAdmin(UserRole::Support);
        $this->assertFalse(CouponResource::canDelete($clean));
    }

    /** Yetki (satır 51, 69). */
    public function test_the_abilities_split_between_the_roles_as_documented(): void
    {
        $matrix = [
            'admin' => ['viewAny' => true, 'create' => true, 'update' => true, 'assign' => true, 'toggle' => true],
            'support' => ['viewAny' => true, 'create' => false, 'update' => false, 'assign' => false, 'toggle' => false],
            'editor' => ['viewAny' => false, 'create' => false, 'update' => false, 'assign' => false, 'toggle' => false],
        ];
        foreach ($matrix as $role => $abilities) {
            $this->actingAsAdmin(UserRole::from($role));
            foreach ($abilities as $ability => $expected) {
                $this->assertSame($expected, CouponResource::allows($ability), "$role $ability");
            }
        }
    }

    /** Toplu silme (satır 68, 73). */
    public function test_bulk_delete_skips_used_coupons_and_removes_the_rest(): void
    {
        $free = Coupon::factory()->count(2)->create();
        $used = Coupon::factory()->create(['used_count' => 2]);

        Livewire::test(ListCoupons::class)->selectTableRecords($free->push($used)->all())->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertSame(1, Coupon::query()->count());
        $this->assertTrue(Coupon::query()->whereKey($used->getKey())->exists());
    }

    /** Sapma: tutar alanı sayı girişidir (satır 74). */
    public function test_the_amount_field_is_a_numeric_input(): void
    {
        $page = Livewire::test(CreateCoupon::class)->fillForm(['type' => CouponType::Amount]);
        $this->assertTrue($this->formField($page, 'value')->isNumeric());
        $this->assertTrue($this->formField($page, 'min_basket')->isNumeric());
    }
}
