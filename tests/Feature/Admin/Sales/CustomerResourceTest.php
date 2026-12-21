<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\UserRole;
use App\Events\CouponAssigned;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\CouponsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Customers\RelationManagers\PointEntriesRelationManager;
use App\Models\Address;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\PointEntry;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class CustomerResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_address_opens_in_lower_case_too(): void
    {
        $this->actingAsAdmin();
        $customer = User::factory()->create();

        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))->assertOk();
        $this->get('/admin/customers/'.strtolower($customer->customer_number))->assertOk();
    }

    public function test_the_list_shows_customers_but_not_panel_users(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = User::factory()->create();
        Order::factory()->for($customer)->count(2)->create();

        $this->get(CustomerResource::getUrl('index'))->assertOk()->assertSee($customer->customer_number);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$customer])
            ->assertCanNotSeeTableRecords([$admin])
            ->assertTableColumnStateSet('orders_count', 2, $customer);
    }

    public function test_the_customer_page_opens_with_its_tabs(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $customer = User::factory()->create();
        Address::factory()->for($customer)->create();
        $order = Order::factory()->for($customer)->create();
        PointEntry::factory()->for($customer)->create();

        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))
            ->assertOk()
            ->assertSee($customer->customer_number);

        Livewire::test(OrdersRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertCanSeeTableRecords([$order]);
    }

    public function test_customers_and_editors_cannot_open_the_section(): void
    {
        $customer = User::factory()->create();

        $this->actingAsCustomer();
        $this->get(CustomerResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))->assertForbidden();
    }

    public function test_a_panel_user_is_not_reachable_as_a_customer(): void
    {
        $this->actingAsAdmin();
        $other = User::factory()->admin()->create();

        $this->get(CustomerResource::getUrl('view', ['record' => $other]))->assertNotFound();
    }

    public function test_the_profile_is_edited(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $customer = User::factory()->create();

        Livewire::test(EditCustomer::class, ['record' => $customer->getKey()])
            ->fillForm(['first_name' => 'Deniz', 'email' => 'Deniz@Example.com'])
            ->call('save')
            ->assertHasNoFormErrors();

        $customer->refresh();
        $this->assertSame('Deniz', $customer->first_name);
        $this->assertSame('deniz@example.com', $customer->email);
    }

    public function test_points_are_added_with_a_reason(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = User::factory()->create();

        Livewire::test(PointEntriesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('adjustPoints')->table(), data: ['points' => 250, 'reason' => 'Geciken kargo için özür.'])
            ->assertHasNoFormErrors();

        $entry = PointEntry::query()->where('user_id', $customer->id)->sole();
        $this->assertSame(PointEntryType::Adjust, $entry->type);
        $this->assertSame(PointEntryStatus::Available, $entry->status);
        $this->assertSame(250, $entry->remaining);
        $this->assertSame('Geciken kargo için özür.', $entry->meta['reason']);
        $this->assertSame($admin->id, $entry->meta['by']);
        $this->assertSame(250, $customer->loyaltyAccount()->value('balance_available'));
    }

    public function test_points_are_taken_from_the_earliest_expiry_and_never_below_zero(): void
    {
        $this->actingAsAdmin();
        $customer = User::factory()->create();
        $later = PointEntry::factory()->for($customer)->expiringIn(200)->create(['points' => 100, 'remaining' => 100]);
        $sooner = PointEntry::factory()->for($customer)->expiringIn(20)->create(['points' => 100, 'remaining' => 100]);

        Livewire::test(PointEntriesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('adjustPoints')->table(), data: ['points' => -150, 'reason' => 'Hatalı yükleme.'])
            ->assertHasNoFormErrors();

        $this->assertSame(0, $sooner->refresh()->remaining);
        $this->assertSame(50, $later->refresh()->remaining);
        $this->assertSame(50, $customer->loyaltyAccount()->value('balance_available'));

        Livewire::test(PointEntriesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('adjustPoints')->table(), data: ['points' => -80, 'reason' => 'Fazla.'])
            ->assertNotified();

        $this->assertSame(50, $later->refresh()->remaining);
        $this->assertSame(1, PointEntry::query()->where('user_id', $customer->id)->where('type', PointEntryType::Adjust)->count());
    }

    public function test_support_cannot_adjust_points_or_assign_coupons(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $customer = User::factory()->create();

        Livewire::test(PointEntriesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertActionHidden(TestAction::make('adjustPoints')->table());

        Livewire::test(CouponsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertActionHidden(TestAction::make('assignCoupon')->table());
    }

    public function test_a_personal_coupon_is_assigned_and_announced(): void
    {
        Event::fake([CouponAssigned::class]);
        $this->actingAsAdmin();
        $customer = User::factory()->create();

        Livewire::test(CouponsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('assignCoupon')->table(), data: [
                'type' => CouponType::Amount->value,
                'value' => '150',
                'min_basket' => '500',
                'expires_at' => now()->addDays(10)->toDateString(),
                'description' => 'Beklettiğimiz için.',
            ])
            ->assertHasNoFormErrors();

        $coupon = Coupon::query()->where('user_id', $customer->id)->sole();
        $this->assertSame(15000, $coupon->value);
        $this->assertSame(50000, $coupon->min_basket);
        $this->assertSame(CouponSource::Manual, $coupon->source);
        $this->assertStringStartsWith('KISI-', $coupon->code);
        Event::assertDispatched(CouponAssigned::class, fn (CouponAssigned $event): bool => $event->coupon->is($coupon) && $event->user->is($customer));
    }

    public function test_marketing_consent_is_withdrawn(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $customer = User::factory()->withMarketingConsent()->create();

        Livewire::test(ViewCustomer::class, ['record' => $customer->getKey()])
            ->callAction('withdrawConsent', data: ['channels' => ['marketing_email']])
            ->assertHasNoFormErrors();

        $this->assertFalse($customer->refresh()->marketing_email);
        $this->assertDatabaseHas('admin_notes', ['notable_id' => $customer->id, 'notable_type' => $customer->getMorphClass()]);
    }
}
