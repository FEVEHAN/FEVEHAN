<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Resources\Carts\Pages\ListCarts;
use App\Filament\Resources\Referrals\Pages\ListReferrals;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CartAndReferralResourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_editor_sees_the_carts_that_hold_something_and_not_the_empty_ones(): void
    {
        $full = Cart::factory()->create();
        CartItem::factory()->create(['cart_id' => $full->id]);
        $empty = Cart::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Editor]));

        Livewire::test(ListCarts::class)
            ->assertCanSeeTableRecords([$full])
            ->assertCanNotSeeTableRecords([$empty]);
    }

    public function test_an_editor_sees_the_invites_and_a_customer_does_not(): void
    {
        $referral = Referral::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Editor]));

        Livewire::test(ListReferrals::class)->assertCanSeeTableRecords([$referral]);

        $this->actingAs(User::factory()->create());

        $this->get(ListReferrals::getUrl())->assertForbidden();
        $this->get(ListCarts::getUrl())->assertForbidden();
    }

    public function test_a_member_cart_and_an_invite_show_the_person_and_can_be_searched_by_name(): void
    {
        $member = User::factory()->create(['first_name' => 'Selin', 'last_name' => 'Karaca']);
        $cart = Cart::factory()->create(['user_id' => $member->id]);
        CartItem::factory()->create(['cart_id' => $cart->id]);
        $other = Cart::factory()->create(['user_id' => User::factory()->create(['first_name' => 'Mert', 'last_name' => 'Yildiz'])->id]);
        CartItem::factory()->create(['cart_id' => $other->id]);
        $referral = Referral::factory()->create(['referrer_id' => $member->id]);
        $otherReferral = Referral::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => UserRole::Editor]));

        Livewire::test(ListCarts::class)
            ->assertSee('Selin Karaca')
            ->searchTable('Karaca')
            ->assertCanSeeTableRecords([$cart])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListReferrals::class)
            ->assertSee('Selin Karaca')
            ->searchTable('Selin')
            ->assertCanSeeTableRecords([$referral])
            ->assertCanNotSeeTableRecords([$otherReferral]);
    }
}
