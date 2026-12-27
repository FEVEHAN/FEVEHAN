<?php

namespace Tests\Feature\Admin;

use App\Filament\Auth\EditProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class PanelProfileTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_profile_shows_and_saves_the_first_and_last_name(): void
    {
        $user = $this->actingAsAdmin();
        $user->forceFill(['first_name' => 'Ayşe', 'last_name' => 'Kaya'])->save();
        $this->actingAs($user->fresh());

        Livewire::test(EditProfile::class)
            ->assertSchemaStateSet(['first_name' => 'Ayşe', 'last_name' => 'Kaya'])
            ->fillForm(['first_name' => 'Elif', 'last_name' => 'Demir'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Elif Demir', $user->refresh()->full_name);
    }
}
