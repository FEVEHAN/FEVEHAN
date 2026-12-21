<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\UserRole;
use App\Events\CouponAssigned;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Resources\Coupons\Pages\ViewCoupon;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class CouponResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_sees_the_list_and_the_coupon_page(): void
    {
        $this->actingAsAdmin();
        $coupon = Coupon::factory()->amount(30000)->create(['code' => 'KIS300']);
        CouponRedemption::factory()->for($coupon)->create(['amount' => 30000]);

        $this->get(CouponResource::getUrl('index'))->assertOk()->assertSee('KIS300');
        $this->get(CouponResource::getUrl('view', ['record' => $coupon]))
            ->assertOk()
            ->assertSee('KIS300')
            ->assertSee('300,00');
    }

    public function test_customer_is_forbidden(): void
    {
        $this->actingAsCustomer();

        $this->get(CouponResource::getUrl('index'))->assertForbidden();
    }

    public function test_editor_is_forbidden_and_support_may_only_look(): void
    {
        $coupon = Coupon::factory()->create();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(CouponResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Support);
        $this->get(CouponResource::getUrl('index'))->assertOk();
        $this->get(CouponResource::getUrl('create'))->assertForbidden();
        $this->get(CouponResource::getUrl('edit', ['record' => $coupon]))->assertForbidden();
    }

    public function test_an_amount_coupon_is_stored_in_kurus(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'yeniyil150',
                'type' => CouponType::Amount,
                'value' => '150',
                'min_basket' => '500',
                'source' => CouponSource::Campaign,
                'usage_limit' => 100,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $coupon = Coupon::query()->sole();

        $this->assertSame('YENIYIL150', $coupon->code);
        $this->assertSame(CouponType::Amount, $coupon->type);
        $this->assertSame(15000, $coupon->value);
        $this->assertSame(50000, $coupon->min_basket);
        $this->assertNull($coupon->max_discount);
        $this->assertSame(100, $coupon->usage_limit);
    }

    public function test_a_percent_coupon_keeps_the_percent_and_its_cap_in_kurus(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'KIS15',
                'type' => CouponType::Percent,
                'value' => 15,
                'max_discount' => '250.5',
                'source' => CouponSource::Campaign,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $coupon = Coupon::query()->sole();

        $this->assertSame(15, $coupon->value);
        $this->assertSame(25050, $coupon->max_discount);
        $this->assertSame(0, $coupon->min_basket);
    }

    public function test_the_form_rejects_a_taken_code_and_a_percent_over_100(): void
    {
        $this->actingAsAdmin();
        Coupon::factory()->create(['code' => 'KIS15']);

        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'kis15',
                'type' => CouponType::Percent,
                'value' => 120,
                'source' => CouponSource::Campaign,
            ])
            ->call('create')
            ->assertHasFormErrors(['code', 'value']);

        $this->assertSame(1, Coupon::query()->count());
    }

    public function test_a_personal_coupon_is_announced_to_its_customer(): void
    {
        Event::fake([CouponAssigned::class]);
        $this->actingAsAdmin();
        $customer = User::factory()->create();

        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'ELIF20',
                'type' => CouponType::Percent,
                'value' => 20,
                'source' => CouponSource::Manual,
                'user_id' => $customer->getKey(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $coupon = Coupon::query()->sole();
        $this->assertSame($customer->getKey(), $coupon->user_id);

        Event::assertDispatched(CouponAssigned::class, fn (CouponAssigned $event): bool => $event->coupon->is($coupon) && $event->user->is($customer));
    }

    public function test_a_free_shipping_coupon_saves_no_value(): void
    {
        $this->actingAsAdmin();
        $coupon = Coupon::factory()->percent(10)->create(['max_discount' => 20000]);

        Livewire::test(EditCoupon::class, ['record' => $coupon->getKey()])
            ->fillForm(['type' => CouponType::FreeShipping])
            ->call('save')
            ->assertHasNoFormErrors();

        $coupon->refresh();
        $this->assertSame(CouponType::FreeShipping, $coupon->type);
        $this->assertSame(0, $coupon->value);
        $this->assertNull($coupon->max_discount);
    }

    public function test_assigning_a_public_coupon_gives_the_customer_a_personal_copy(): void
    {
        Event::fake([CouponAssigned::class]);
        $this->actingAsAdmin();
        $customer = User::factory()->create();
        $coupon = Coupon::factory()->amount(30000)->minimum(150000)->create(['code' => 'KIS300', 'per_user_limit' => 1]);

        Livewire::test(ViewCoupon::class, ['record' => $coupon->getKey()])
            ->callAction('assign', data: ['user_id' => $customer->getKey()])
            ->assertHasNoFormErrors();

        $personal = Coupon::query()->where('user_id', $customer->getKey())->sole();

        $this->assertStringStartsWith('KIS300-', $personal->code);
        $this->assertSame(30000, $personal->value);
        $this->assertSame(150000, $personal->min_basket);
        $this->assertSame(1, $personal->usage_limit);
        $this->assertSame(CouponSource::Manual, $personal->source);
        $this->assertNull($coupon->refresh()->user_id);

        Event::assertDispatched(CouponAssigned::class, fn (CouponAssigned $event): bool => $event->coupon->is($personal) && $event->user->is($customer));
    }

    public function test_support_cannot_assign_or_switch_off_a_coupon(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $coupon = Coupon::factory()->create();

        Livewire::test(ViewCoupon::class, ['record' => $coupon->getKey()])
            ->assertActionHidden('assign')
            ->assertActionHidden('toggle');
    }

    public function test_a_used_coupon_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $used = Coupon::factory()->create(['used_count' => 1]);
        CouponRedemption::factory()->for($used)->create();
        $unused = Coupon::factory()->create();

        Livewire::test(ListCoupons::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($used))
            ->callAction(TestAction::make(DeleteAction::class)->table($unused));

        $this->assertModelExists($used);
        $this->assertSoftDeleted($unused);
    }

    public function test_filters_find_expired_coupons(): void
    {
        $this->actingAsAdmin();
        $live = Coupon::factory()->create();
        $expired = Coupon::factory()->expired()->create();

        Livewire::test(ListCoupons::class)
            ->filterTable('expired', true)
            ->assertCanSeeTableRecords([$expired])
            ->assertCanNotSeeTableRecords([$live]);
    }
}
