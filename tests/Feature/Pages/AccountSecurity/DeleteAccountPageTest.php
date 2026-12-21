<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Domain\Auth\AccountDeletion;
use App\Events\AccountDeleted;
use App\Models\LoyaltyAccount;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

/**
 * Hesabı Sil: what is kept and what goes, the open things to finish, the
 * form (password and the box); the account closes at once and is erased
 * after the grace days.
 */
class DeleteAccountPageTest extends AccountSecurityTestCase
{
    #[Test]
    public function the_turkish_page_shows_what_goes_and_the_form(): void
    {
        $user = $this->customer();
        LoyaltyAccount::factory()->for($user)->create(['balance_available' => 1240]);

        $response = $this->actingAs($user)->get('/hesabim/hesabi-sil/')->assertOk();

        $this->assertTitle($response, 'Hesabı Sil');
        $response
            ->assertSee('30 Gün İçinde Fikrinizi Değiştirebilirsiniz')
            ->assertSee('<h3 class="contrast__title" id="ct-yes">Saklananlar</h3>', false)
            ->assertDontSee('Faturalar ve sipariş kayıtları')
            ->assertSee('1.240 Puan · 124,00', false)
            ->assertSee('1.240 puan, 0 kupon ve hediye kartı bakiyesi.', false)
            ->assertSee('action="'.route('delete-account.destroy').'"', false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('name="reason" value="privacy"', false)
            ->assertSee('id="da-password"', false)
            ->assertSee('name="confirm" required', false)
            ->assertSee('href="'.route('profile').'">Hesap Bilgilerim</a>', false);
    }

    #[Test]
    public function the_english_page_renders(): void
    {
        $response = $this->actingAs($this->customer())->get('/en/account/delete-account/')->assertOk();

        $this->assertTitle($response, 'Delete Account');
        $response->assertSee('What Is Deleted and What Stays?');
    }

    #[Test]
    public function a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/hesabim/hesabi-sil/')->assertRedirect(route('login'));
    }

    #[Test]
    public function a_wrong_password_or_no_confirmation_keeps_the_account(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->from(route('delete-account'))->delete(route('delete-account.destroy'), ['password' => 'yanlış'])
            ->assertRedirect(route('delete-account'))
            ->assertSessionHasErrors(['password', 'confirm']);

        $this->assertNull($user->fresh()->deletion_requested_at);
        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function the_account_closes_and_is_erased_after_the_grace_days(): void
    {
        Event::fake([AccountDeleted::class]);
        $user = $this->customer();

        $this->actingAs($user)->delete(route('delete-account.destroy'), [
            'reason' => 'privacy',
            'note' => 'Teşekkürler.',
            'password' => 'password',
            'confirm' => 'on',
        ])->assertStatus(303)->assertRedirect(route('home'))->assertSessionHas('status');

        $this->assertGuest();
        $user->refresh();
        $this->assertNotNull($user->deletion_requested_at);
        $this->assertSame('privacy', $user->deletion_reason);

        $this->travel(AccountDeletion::GRACE_DAYS + 1)->days();
        $this->assertSame(1, app(AccountDeletion::class)->purgeDue());
        $this->assertNull($user->fresh());
        Event::assertDispatched(AccountDeleted::class, fn (AccountDeleted $event): bool => $event->email === 'elif.demir@fevehan.com');
    }

    #[Test]
    public function an_account_without_a_password_is_closed_with_the_box_alone(): void
    {
        $user = $this->customer(['password' => null]);

        $this->actingAs($user)->get('/hesabim/hesabi-sil/')->assertOk()->assertDontSee('id="da-password"', false);

        $this->actingAs($user)->delete(route('delete-account.destroy'), ['confirm' => 'on'])->assertStatus(303);
        $this->assertNotNull($user->fresh()->deletion_requested_at);
    }
}
