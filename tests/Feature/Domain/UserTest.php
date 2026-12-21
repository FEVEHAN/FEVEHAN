<?php

namespace Tests\Feature\Domain;

use App\Enums\LoyaltyTier;
use App\Models\LoyaltyAccount;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_new_account_gets_a_customer_number_and_a_referral_code(): void
    {
        $user = User::factory()->create(['first_name' => 'Şule']);

        $this->assertSame('MUS-000001', $user->customer_number);
        $this->assertMatchesRegularExpression('/^sule\d{3}$/', $user->referral_code);
    }

    public function test_names_and_initials_follow_turkish_case(): void
    {
        $user = User::factory()->make(['first_name' => 'ilker', 'last_name' => 'ışık']);

        $this->assertSame('ilker ışık', $user->full_name);
        $this->assertSame('İI', $user->initials);
    }

    public function test_short_name_keeps_the_first_name_and_the_initial(): void
    {
        $user = User::factory()->make(['first_name' => 'Elif', 'last_name' => 'Demir']);

        $this->assertSame('Elif D.', $user->short_name);
    }

    public function test_only_admins_open_the_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue(User::factory()->admin()->make()->canAccessPanel($panel));
        $this->assertFalse(User::factory()->make()->canAccessPanel($panel));
    }

    public function test_an_account_without_a_password_is_not_activated(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $this->assertFalse($user->hasPassword());
        $this->assertFalse($user->is_activated);
    }

    public function test_email_verification_is_not_required_to_sign_in(): void
    {
        $this->assertNotInstanceOf(MustVerifyEmail::class, new User);
    }

    public function test_tier_defaults_to_member_without_a_loyalty_account(): void
    {
        $member = User::factory()->create();
        $silver = LoyaltyAccount::factory()->silver()->create()->user;

        $this->assertSame(LoyaltyTier::Member, $member->tier());
        $this->assertSame(LoyaltyTier::Silver, $silver->tier());
    }
}
