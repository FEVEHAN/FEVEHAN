<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\UserRole;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class AdminResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_only_the_administrator_manages_panel_users(): void
    {
        $this->actingAsAdmin();
        $this->get(AdminResource::getUrl('index'))->assertOk();

        $this->actingAsAdmin(UserRole::Support);
        $this->get(AdminResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(AdminResource::getUrl('create'))->assertForbidden();
    }

    public function test_customers_are_not_listed(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = User::factory()->create();

        Livewire::test(ListAdmins::class)
            ->assertCanSeeTableRecords([$admin])
            ->assertCanNotSeeTableRecords([$customer]);
    }

    public function test_a_panel_user_is_created_with_a_role(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateAdmin::class)
            ->fillForm([
                'first_name' => 'Selin',
                'last_name' => 'Kaya',
                'email' => 'Selin@Example.com',
                'role' => UserRole::Editor->value,
                'password' => 'Uzun-Parola-2026',
                'password_confirmation' => 'Uzun-Parola-2026',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('email', 'selin@example.com')->sole();
        $this->assertTrue($user->is_admin);
        $this->assertSame(UserRole::Editor, $user->role);
        $this->assertTrue(Hash::check('Uzun-Parola-2026', $user->password));
    }

    public function test_an_empty_password_keeps_the_old_one(): void
    {
        $this->actingAsAdmin();
        $other = User::factory()->admin()->create(['role' => UserRole::Support, 'password' => 'Eski-Parola-2026']);

        Livewire::test(EditAdmin::class, ['record' => $other->getKey()])
            ->fillForm(['first_name' => 'Yeni', 'role' => UserRole::Admin->value, 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $other->refresh();
        $this->assertSame('Yeni', $other->first_name);
        $this->assertSame(UserRole::Admin, $other->role);
        $this->assertTrue(Hash::check('Eski-Parola-2026', $other->password));
    }

    public function test_nobody_deletes_themself_or_the_last_administrator(): void
    {
        $admin = $this->actingAsAdmin();
        $support = User::factory()->admin()->create(['role' => UserRole::Support]);

        Livewire::test(ListAdmins::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($admin))
            ->assertActionVisible(TestAction::make(DeleteAction::class)->table($support));

        Livewire::test(EditAdmin::class, ['record' => $admin->getKey()])
            ->fillForm(['role' => UserRole::Support->value])
            ->call('save');

        $this->assertSame(UserRole::Admin, $admin->refresh()->role);
    }
}
