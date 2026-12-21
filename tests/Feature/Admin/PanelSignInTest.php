<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\LoginActivity;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The panel's own sign-in page writes to the same sign-in history as the
 * shop's, a wrong password is recorded as a blocked attempt, and too many
 * wrong tries close the door for a while.
 */
class PanelSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
    }

    public function test_a_panel_sign_in_and_a_wrong_password_are_in_the_history(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin, 'email' => 'yonetici@example.com', 'password' => 'right-password-1']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'yonetici@example.com', 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertSame(1, LoginActivity::query()->where('user_id', $admin->id)->where('succeeded', false)->count());

        Livewire::test(Login::class)
            ->fillForm(['email' => 'yonetici@example.com', 'password' => 'right-password-1'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertSame(1, LoginActivity::query()->where('user_id', $admin->id)->where('succeeded', true)->count());
    }

    public function test_too_many_wrong_tries_close_the_door(): void
    {
        User::factory()->admin()->create(['role' => UserRole::Admin, 'email' => 'yonetici@example.com', 'password' => 'right-password-1']);

        $page = Livewire::test(Login::class);

        foreach (range(1, 6) as $try) {
            $page->fillForm(['email' => 'yonetici@example.com', 'password' => 'wrong-'.$try])->call('authenticate');
        }

        $page->fillForm(['email' => 'yonetici@example.com', 'password' => 'right-password-1'])->call('authenticate')
            ->assertNotified();

        $this->assertFalse(auth()->check());
    }
}
