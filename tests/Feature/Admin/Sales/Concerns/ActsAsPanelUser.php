<?php

namespace Tests\Feature\Admin\Sales\Concerns;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Facades\Filament;

/**
 * Signs a panel user in for the admin panel tests: the administrator by
 * default, the support team or the editor to check the role table, a
 * customer to check that the panel answers 403.
 */
trait ActsAsPanelUser
{
    protected function actingAsAdmin(UserRole $role = UserRole::Admin): User
    {
        $user = User::factory()->admin()->create(['role' => $role]);

        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        return $user;
    }

    protected function actingAsCustomer(): User
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        return $user;
    }
}
