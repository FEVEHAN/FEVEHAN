<?php

namespace Tests\Feature\Admin\Catalog\Concerns;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Facades\Filament;

/**
 * Signs a panel user in for the catalog, content and settings tests: the
 * administrator by default, the editor or the support team to check the
 * role table, a customer to check that the panel answers 403.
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
