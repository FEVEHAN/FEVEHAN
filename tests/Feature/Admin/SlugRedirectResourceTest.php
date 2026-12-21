<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Resources\SlugRedirects\Pages\ListSlugRedirects;
use App\Models\SlugRedirect;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SlugRedirectResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_editor_sees_the_old_addresses_but_only_an_administrator_removes_one(): void
    {
        $redirect = SlugRedirect::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Editor]));

        Livewire::test(ListSlugRedirects::class)
            ->assertCanSeeTableRecords([$redirect])
            ->assertActionHidden(TestAction::make('delete')->table($redirect));

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Admin]));

        Livewire::test(ListSlugRedirects::class)
            ->callAction(TestAction::make('delete')->table($redirect));

        $this->assertModelMissing($redirect);
    }

    public function test_a_customer_does_not_open_the_list(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(ListSlugRedirects::getUrl())->assertForbidden();
    }
}
