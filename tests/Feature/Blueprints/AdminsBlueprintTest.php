<?php

namespace Tests\Feature\Blueprints;

use App\Enums\UserRole;
use App\Filament\Pages\Reports\SalesSummaryReport;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/admins.md */
class AdminsBlueprintTest extends TestCase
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
        return $over + [
            'first_name' => 'Selin', 'last_name' => 'Kaya', 'email' => 'selin@example.com',
            'role' => UserRole::Editor->value, 'password' => 'Uzun-Parola-2026', 'password_confirmation' => 'Uzun-Parola-2026',
        ];
    }

    public function test_navigation_follows_the_blueprint(): void
    {
        $this->assertSame(2, (new \ReflectionClass(AdminResource::class))->getProperty('navigationSort')->getValue());
        $this->assertSame(['index', 'create', 'edit'], array_keys(AdminResource::getPages()));
    }

    public function test_the_list_has_the_documented_columns_and_the_role_filter(): void
    {
        $this->assertListHas(ListAdmins::class, columns: ['full_name', 'role', 'last_login_at', 'created_at'], filters: ['role']);
    }

    public function test_the_form_checks_names_email_and_password(): void
    {
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['first_name' => '']))->call('create')->assertHasFormErrors(['first_name' => 'required']);
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['last_name' => str_repeat('a', 61)]))->call('create')->assertHasFormErrors(['last_name' => 'max']);
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['email' => 'bozuk']))->call('create')->assertHasFormErrors(['email']);
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['password' => '', 'password_confirmation' => '']))->call('create')->assertHasFormErrors(['password' => 'required']);
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['password_confirmation' => 'baska']))->call('create')->assertHasFormErrors(['password']);
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['password' => '123', 'password_confirmation' => '123']))->call('create')->assertHasFormErrors(['password']);
    }

    public function test_the_email_is_unique_and_the_role_is_one_of_the_three_staff_roles(): void
    {
        User::factory()->create(['email' => 'selin@example.com']);

        Livewire::test(CreateAdmin::class)->fillForm($this->valid())->call('create')->assertHasFormErrors(['email']);
        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['email' => 'x@example.com', 'role' => UserRole::Customer->value]))->call('create')->assertHasFormErrors(['role']);
    }

    /** Satır 7. */
    public function test_only_an_is_admin_user_may_enter_the_panel(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue(User::factory()->admin()->create()->canAccessPanel($panel));
        $this->assertFalse(User::factory()->create()->canAccessPanel($panel));
    }

    /** Satır 11, 41. */
    public function test_only_the_administrator_role_sees_the_resource_and_the_others_get_403(): void
    {
        foreach ([UserRole::Support, UserRole::Editor] as $role) {
            $this->actingAsAdmin($role);
            $this->assertFalse(AdminResource::allows('viewAny'));
            $this->get(AdminResource::getUrl('index'))->assertForbidden();
        }
        $this->actingAsAdmin();
        $this->get(AdminResource::getUrl('index'))->assertOk();
        $this->actingAs(User::factory()->create());
        $this->get('/admin/admins')->assertForbidden();
    }

    /** Satır 15: Yönetici her şey. */
    public function test_the_administrator_has_the_money_the_reports_and_the_staff_abilities(): void
    {
        $this->actingAsAdmin();
        foreach ([[OrderResource::class, ['refund', 'cancel']], [CustomerResource::class, ['adjustPoints', 'assignCoupon']], [ReturnRequestResource::class, ['refund']], [AdminResource::class, ['viewAny', 'create', 'update', 'delete']]] as [$resource, $abilities]) {
            foreach ($abilities as $ability) {
                $this->assertTrue($resource::allows($ability), $resource.' '.$ability);
            }
        }
        $this->assertTrue(SalesSummaryReport::canAccess());
    }

    /** Satır 16: Destek. */
    public function test_support_gets_the_documented_scope_and_not_the_money_points_coupons_or_private_files(): void
    {
        $this->actingAsAdmin(UserRole::Support);

        $open = [[OrderResource::class, ['viewAny', 'ship', 'deliver', 'updateOrder']], [ReturnRequestResource::class, ['viewAny', 'approve', 'reject']], [CustomerResource::class, ['viewAny', 'update']], [ContactRequestResource::class, ['viewAny', 'changeStatus']], [NotificationLogResource::class, ['viewAny']], [CouponResource::class, ['viewAny']]];
        foreach ($open as [$resource, $abilities]) {
            foreach ($abilities as $ability) {
                $this->assertTrue($resource::allows($ability), $resource.' '.$ability);
            }
        }
        $shut = [[OrderResource::class, ['cancel', 'refund']], [ReturnRequestResource::class, ['refund']], [CustomerResource::class, ['adjustPoints', 'assignCoupon']], [FormSubmissionResource::class, ['downloadCv']], [KvkkRequestResource::class, ['revealIdentity']], [CouponResource::class, ['create', 'update']]];
        foreach ($shut as [$resource, $abilities]) {
            foreach ($abilities as $ability) {
                $this->assertFalse($resource::allows($ability), $resource.' '.$ability);
            }
        }
    }

    /** Satır 21. */
    public function test_the_role_badge_is_neutral_grey_and_the_default_order_is_by_first_name(): void
    {
        $zeynep = User::factory()->admin()->create(['first_name' => 'Zeynep', 'role' => UserRole::Support]);
        $ali = User::factory()->admin()->create(['first_name' => 'Ali', 'role' => UserRole::Editor]);

        Livewire::test(ListAdmins::class)->assertCanSeeTableRecords([$ali, $zeynep], inOrder: true)
            ->assertTableColumnExists('role', fn ($column) => $column->isBadge() && $column->getColor('x') === 'gray')
            ->assertTableColumnFormattedStateSet('role', UserRole::Editor->label(), $ali)
            ->assertSeeText($ali->email);
    }

    /** Satır 25. */
    public function test_the_form_has_the_documented_fields_and_the_role_choices_and_is_admin_is_always_set(): void
    {
        $page = Livewire::test(CreateAdmin::class);
        $this->assertSame(['admin', 'editor', 'support'], collect(array_keys($this->formField($page, 'role')->getOptions()))->sort()->values()->all());
        $page->assertFormFieldDoesNotExist('is_admin');

        Livewire::test(CreateAdmin::class)->fillForm($this->valid(['email' => 'Yeni@Example.com']))->call('create')->assertHasNoFormErrors();
        $this->assertTrue(User::query()->where('email', 'yeni@example.com')->sole()->is_admin);

        $existing = User::factory()->admin()->create(['role' => UserRole::Support]);
        Livewire::test(EditAdmin::class, ['record' => $existing->getKey()])->fillForm(['password' => '', 'password_confirmation' => ''])->call('save')->assertHasNoFormErrors();
    }

    /** Satır 29. */
    public function test_a_deleted_staff_member_is_gone_from_the_list_and_cannot_enter_the_panel(): void
    {
        $staff = User::factory()->admin()->create(['role' => UserRole::Support]);

        Livewire::test(ListAdmins::class)->callAction(TestAction::make(DeleteAction::class)->table($staff));

        $this->assertNull(User::query()->find($staff->getKey()));
    }
}
