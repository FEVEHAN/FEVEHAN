<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\CouponSource;
use App\Enums\OrderStatus;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\UserRole;
use App\Events\CouponAssigned;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\CouponsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\PointEntriesRelationManager;
use App\Filament\Resources\Customers\Support\PointAdjustment;
use App\Filament\Resources\Shared\Display;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\PointEntry;
use App\Models\PointRedemption;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/customers.md */
class CustomersBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_there_is_no_create_page_and_no_delete_and_the_address_carries_the_id(): void
    {
        $customer = User::factory()->create();

        $this->assertSame(['index', 'view', 'edit'], array_keys(CustomerResource::getPages()));
        $this->assertFalse(CustomerResource::canCreate());
        $this->assertFalse(CustomerResource::canDelete($customer));
        $this->assertStringEndsWith('/admin/customers/'.$customer->customer_number, CustomerResource::getUrl('view', ['record' => $customer]));
    }

    public function test_the_list_has_the_documented_columns_and_filters(): void
    {
        $this->assertListHas(ListCustomers::class, columns: ['customer_number', 'full_name', 'phone', 'orders_count', 'spend_total', 'loyaltyAccount.tier', 'loyaltyAccount.balance_available', 'marketing_email', 'last_login_at', 'created_at'], filters: ['tier', 'marketing_email', 'marketing_sms', 'deletion_requested', 'without_orders', 'created_at']);
    }

    public function test_the_total_spend_leaves_out_cancelled_and_waiting_orders(): void
    {
        $customer = User::factory()->create();
        Order::factory()->create(['user_id' => $customer->getKey(), 'status' => OrderStatus::Delivered, 'grand_total' => 10000]);
        Order::factory()->create(['user_id' => $customer->getKey(), 'status' => OrderStatus::Cancelled, 'grand_total' => 99900]);
        Order::factory()->create(['user_id' => $customer->getKey(), 'status' => OrderStatus::PendingPayment, 'grand_total' => 88800]);

        Livewire::test(ListCustomers::class)
            ->assertTableColumnFormattedStateSet('spend_total', Display::money(10000), $customer)
            ->assertTableColumnStateSet('orders_count', 3, $customer);
    }

    public function test_the_consent_filter_narrows_the_list(): void
    {
        $consenting = User::factory()->withMarketingConsent()->create();
        $quiet = User::factory()->create(['marketing_email' => false, 'marketing_sms' => false]);

        Livewire::test(ListCustomers::class)->filterTable('marketing_email', true)->assertCanSeeTableRecords([$consenting])->assertCanNotSeeTableRecords([$quiet]);
    }

    public function test_the_without_orders_filter_narrows_the_list(): void
    {
        $fresh = User::factory()->create();
        $buyer = User::factory()->create();
        Order::factory()->create(['user_id' => $buyer->getKey()]);

        Livewire::test(ListCustomers::class)->filterTable('without_orders', true)->assertCanSeeTableRecords([$fresh])->assertCanNotSeeTableRecords([$buyer]);
    }

    public function test_the_deletion_request_filter_narrows_the_list(): void
    {
        $staying = User::factory()->create();
        $leaving = User::factory()->create();
        $leaving->forceFill(['deletion_requested_at' => now()])->save();

        Livewire::test(ListCustomers::class)->filterTable('deletion_requested', true)->assertCanSeeTableRecords([$leaving])->assertCanNotSeeTableRecords([$staying]);
    }

    public function test_the_edit_form_validates_names_and_a_unique_email_and_has_no_password(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();

        $edit = fn () => Livewire::test(EditCustomer::class, ['record' => $customer->getKey()]);

        $edit()->fillForm(['first_name' => ''])->call('save')->assertHasFormErrors(['first_name' => 'required']);
        $edit()->fillForm(['last_name' => str_repeat('a', 61)])->call('save')->assertHasFormErrors(['last_name' => 'max']);
        $edit()->fillForm(['email' => $other->email])->call('save')->assertHasFormErrors(['email']);
        $edit()->assertFormFieldDoesNotExist('password');
    }

    public function test_a_point_adjustment_needs_a_non_zero_amount_and_a_reason_up_to_255(): void
    {
        $customer = User::factory()->create();
        $adjust = fn (array $data) => Livewire::test(PointEntriesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('adjustPoints')->table(), data: $data);

        $adjust(['points' => 0, 'reason' => 'Sıfır'])->assertHasActionErrors(['points']);
        $adjust(['points' => 10, 'reason' => ''])->assertHasActionErrors(['reason' => 'required']);
        $adjust(['points' => 10, 'reason' => str_repeat('a', 256)])->assertHasActionErrors(['reason' => 'max']);
    }

    public function test_an_assigned_coupon_is_single_use_one_per_person_and_free_shipping_needs_no_value(): void
    {
        $customer = User::factory()->create();

        Livewire::test(CouponsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('assignCoupon')->table(), data: ['type' => 'free_shipping', 'expires_at' => now()->addDays(5)->toDateString()])
            ->assertHasNoActionErrors();

        $coupon = Coupon::query()->where('user_id', $customer->getKey())->sole();
        $this->assertMatchesRegularExpression('/^KISI-[A-Z0-9]{6}$/', $coupon->code);
        $this->assertTrue((bool) $coupon->single_use);
        $this->assertSame(1, $coupon->per_user_limit);
    }

    private function adjust(User $customer, array $data)
    {
        return Livewire::test(PointEntriesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('adjustPoints')->table(), data: $data);
    }

    /** Model: satır 7. */
    public function test_the_model_carries_the_customer_fields_and_the_number_format(): void
    {
        foreach (['customer_number', 'first_name', 'last_name', 'email', 'phone', 'phone_country', 'locale', 'birth_date', 'email_verified_at', 'phone_verified_at', 'marketing_email', 'marketing_sms', 'marketing_phone'] as $column) {
            $this->assertTrue(Schema::hasColumn('users', $column), $column);
        }
        $this->assertMatchesRegularExpression('/^MUS-\d{6}$/', User::factory()->create()->customer_number);
    }

    /** Sorgu: satır 13, 49. */
    public function test_only_customers_are_listed_and_staff_are_missing_from_the_list_and_the_address(): void
    {
        $customer = User::factory()->create();
        $staff = User::factory()->admin()->create();

        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$customer])->assertCanNotSeeTableRecords([$staff]);
        $this->get('/admin/customers/'.$staff->getKey())->assertNotFound();
        $this->get('/admin/customers/'.strtolower($customer->customer_number))->assertOk();
        $this->get('/admin/customers/'.$customer->getKey())->assertOk();
    }

    /** Tablo: satır 17. */
    public function test_the_table_columns_have_the_documented_shapes(): void
    {
        $customer = User::factory()->create(['first_name' => 'Elif', 'last_name' => 'Yıldız', 'phone' => '5551112233']);

        Livewire::test(ListCustomers::class)
            ->assertTableColumnExists('customer_number', fn ($column) => $column->isSearchable() && $column->getFontFamily() !== null)
            ->assertTableColumnExists('full_name', fn ($column) => $column->isSearchable())
            ->assertTableColumnExists('orders_count', fn ($column) => $column->getAlignment() !== null)
            ->assertTableColumnExists('spend_total', fn ($column) => $column->getAlignment() !== null && $column->isSortable())
            ->assertTableColumnExists('loyaltyAccount.tier', fn ($column) => $column->isBadge())
            ->assertTableColumnExists('phone', fn ($column) => $column->isToggleable())
            ->searchTable('Yıldız')->assertCanSeeTableRecords([$customer])
            ->searchTable('5551112233')->assertCanSeeTableRecords([$customer])
            ->searchTable($customer->email)->assertCanSeeTableRecords([$customer]);
    }

    /** Filtreler: satır 19 (Seviye ve Kayıt tarihi). */
    public function test_the_tier_and_registration_date_filters_narrow_the_list(): void
    {
        $recent = User::factory()->create(['created_at' => now()]);
        $old = User::factory()->create(['created_at' => now()->subYear()]);

        Livewire::test(ListCustomers::class)
            ->filterTable('created_at', ['from' => now()->subDays(5)->toDateString(), 'until' => now()->toDateString()])
            ->assertCanSeeTableRecords([$recent])->assertCanNotSeeTableRecords([$old])->removeTableFilters();
        $this->assertSame(['member', 'silver', 'gold'], array_slice(array_keys(Livewire::test(ListCustomers::class)->instance()->getTable()->getFilter('tier')->getOptions()), 0, 3));
    }

    /** İzinler: satır 25, 31, 53. */
    public function test_withdrawing_consent_lists_only_open_channels_closes_the_chosen_ones_and_writes_a_note(): void
    {
        $customer = User::factory()->create(['marketing_email' => true, 'marketing_sms' => true, 'marketing_phone' => false]);
        $view = fn () => Livewire::test(ViewCustomer::class, ['record' => $customer->customer_number]);

        $view()->mountAction('withdrawConsent')->assertSchemaComponentExists('channels', 'mountedActionSchema0', fn (CheckboxList $list): bool => array_keys($list->getOptions()) === ['marketing_email', 'marketing_sms']);
        $view()->callAction('withdrawConsent', ['channels' => []])->assertHasActionErrors(['channels' => 'required']);
        $view()->callAction('withdrawConsent', ['channels' => ['marketing_sms']]);

        $customer->refresh();
        $this->assertTrue($customer->marketing_email);
        $this->assertFalse($customer->marketing_sms);
        $this->assertSame(1, $customer->adminNotes()->count());

        $view()->callAction('withdrawConsent', ['channels' => ['marketing_email']]);
        $view()->assertActionHidden('withdrawConsent');
    }

    public function test_consent_cannot_be_given_from_the_panel(): void
    {
        $customer = User::factory()->create(['marketing_email' => false]);
        $page = Livewire::test(EditCustomer::class, ['record' => $customer->customer_number]);

        foreach (['marketing_email', 'marketing_sms', 'marketing_phone'] as $field) {
            $page->assertFormFieldDoesNotExist($field);
        }
    }

    /** Puan düzeltme: satır 32, 51, 59. */
    public function test_a_credit_adds_an_adjust_entry_with_an_expiry_and_the_meta_and_syncs_the_balance(): void
    {
        $customer = User::factory()->create();

        $this->adjust($customer, ['points' => 120, 'reason' => 'Telafi']);

        $entry = PointEntry::query()->where('user_id', $customer->getKey())->sole();
        $this->assertSame(PointEntryType::Adjust, $entry->type);
        $this->assertSame(120, $entry->points);
        $this->assertNotNull($entry->expires_at);
        $this->assertSame('Telafi', $entry->meta['reason']);
        $this->assertSame(auth()->id(), $entry->meta['by']);
        $this->assertSame(auth()->user()->full_name, $entry->meta['by_name']);
        $this->assertSame(120, $customer->loyaltyAccount()->first()->balance_available);
    }

    public function test_a_debit_takes_from_the_earliest_expiring_points_first_keeps_the_trail_and_never_goes_below_zero(): void
    {
        $customer = User::factory()->create();
        $make = fn (int $points, $expires) => PointEntry::query()->create(['user_id' => $customer->getKey(), 'type' => PointEntryType::Adjust, 'status' => PointEntryStatus::Available, 'points' => $points, 'remaining' => $points, 'expires_at' => $expires, 'available_at' => now(), 'idempotency_key' => 'seed:'.$points]);
        $late = $make(100, now()->addMonths(10));
        $early = $make(50, now()->addMonths(2));

        $this->adjust($customer, ['points' => -70, 'reason' => 'Düzeltme']);

        $this->assertSame(0, $early->fresh()->remaining);
        $this->assertSame(80, $late->fresh()->remaining);
        $this->assertSame(2, PointRedemption::query()->count());
        $this->assertSame(80, $customer->loyaltyAccount()->first()->balance_available);

        $this->adjust($customer, ['points' => -500, 'reason' => 'Fazla'])->assertNotified();
        $this->assertSame(80, $customer->loyaltyAccount()->first()->balance_available);
        $this->assertSame(0, PointEntry::query()->where('points', -500)->count());
    }

    public function test_the_loyalty_service_has_no_public_manual_adjustment_method(): void
    {
        $methods = collect((new \ReflectionClass(LoyaltyService::class))->getMethods(\ReflectionMethod::IS_PUBLIC))->map->getName();

        $this->assertFalse($methods->contains(fn (string $name): bool => str_contains(strtolower($name), 'adjust')));
        $this->assertTrue((new \ReflectionClass(PointAdjustment::class))->hasMethod('apply'));
    }

    /** Kupon: satır 33, 52. */
    public function test_an_assigned_coupon_announces_itself_and_carries_the_documented_fields(): void
    {
        Event::fake([CouponAssigned::class]);
        $customer = User::factory()->create();

        Livewire::test(CouponsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('assignCoupon')->table(), data: ['type' => 'amount', 'value' => '75', 'min_basket' => '300', 'expires_at' => now()->addMonth()->toDateString(), 'description' => 'Özür kuponu']);

        $coupon = Coupon::query()->where('user_id', $customer->getKey())->sole();
        $this->assertMatchesRegularExpression('/^KISI-[A-Z0-9]{6}$/', $coupon->code);
        $this->assertSame(7500, $coupon->value);
        $this->assertSame(30000, $coupon->min_basket);
        $this->assertSame(CouponSource::Manual, $coupon->source);
        $this->assertTrue($coupon->single_use);
        $this->assertSame(1, $coupon->per_user_limit);
        Event::assertDispatched(CouponAssigned::class, fn ($event): bool => $event->coupon->is($coupon) && $event->user->is($customer));
    }

    /** Yetki: satır 37, 41. */
    public function test_support_edits_and_withdraws_but_has_neither_points_nor_coupons_and_others_are_shut_out(): void
    {
        $customer = User::factory()->create(['marketing_email' => true]);

        $this->actingAsAdmin(UserRole::Support);
        $this->assertTrue(CustomerResource::allows('view') && CustomerResource::allows('update') && CustomerResource::allows('withdrawConsent'));
        $this->assertFalse(CustomerResource::allows('adjustPoints'));
        $this->assertFalse(CustomerResource::allows('assignCoupon'));
        Livewire::test(ViewCustomer::class, ['record' => $customer->customer_number])->assertActionVisible('withdrawConsent');

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(CustomerResource::getUrl('index'))->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->get('/admin/customers')->assertForbidden();
    }

    /** Satır 72. */
    public function test_the_view_page_shows_the_twelve_month_spend_the_tier_validity_and_the_consent_date(): void
    {
        $customer = User::factory()->create(['marketing_email' => true, 'marketing_consented_at' => now()]);

        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))->assertOk()
            ->assertSeeText('Son 12 Ay Harcama')->assertSeeText('Seviye Geçerliliği')->assertSeeText('İzin Tarihi');
    }
}
