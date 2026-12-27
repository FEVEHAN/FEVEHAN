<?php

namespace Tests\Feature\Loyalty;

use App\Mail\PointsEarned;
use App\Models\LoyaltyAccount;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Tests\Feature\Pages\AccountMember\AccountMemberTestCase;

/**
 * The first tier is named with the word itself (docs/30-operations/50-loyalty.md › Seviyeler):
 * its member is "Üye", never "Üye Üye"; a tier with a name of its own keeps
 * "Gümüş Üye" on a label and "Gümüş üye" in a sentence.
 */
class FirstTierWordingTest extends AccountMemberTestCase
{
    private function member(string $tier = 'member', string $locale = 'tr'): User
    {
        $user = User::factory()->create(['locale' => $locale]);
        $account = LoyaltyAccount::factory()->for($user);
        ($tier === 'silver' ? $account->silver() : $account)->create(['balance_available' => 120]);

        return $user->fresh();
    }

    public function test_the_account_menu_calls_a_first_tier_member_by_the_word_alone(): void
    {
        $this->actingAs($this->member())->get(route('account'))->assertOk()
            ->assertSee('Üye · 120 puan')
            ->assertDontSee('Üye Üye');

        $this->actingAs($this->member('silver'))->get(route('account'))->assertOk()
            ->assertSee('Gümüş Üye · 120 puan');
    }

    public function test_the_english_account_menu_does_the_same(): void
    {
        $this->actingAs($this->member(locale: 'en'))->get(route('en.account'))->assertOk()
            ->assertSee('Member · 120 points')
            ->assertDontSee('Member Member');

        $this->actingAs($this->member('silver', 'en'))->get(route('en.account'))->assertOk()
            ->assertSee('Silver Member · 120 points');
    }

    public function test_the_points_page_words_the_tier_card_and_the_earning_rule(): void
    {
        $this->actingAs($this->member())->get(route('points'))->assertOk()
            ->assertSee('Üye · Puan Bakiyesi')
            ->assertSee('Üye olarak; teslimden 14 gün sonra, iade süresi bitince kesinleşir.')
            ->assertDontSee('Üye Üye')
            ->assertDontSee('Üye üye');

        $this->actingAs($this->member('silver'))->get(route('points'))->assertOk()
            ->assertSee('Gümüş Üye · Puan Bakiyesi')
            ->assertSee('Gümüş üye olarak; teslimden 14 gün sonra, iade süresi bitince kesinleşir.');
    }

    public function test_the_points_e_mail_names_the_first_tier_once(): void
    {
        $user = $this->member();
        $mail = new PointsEarned($user, 89, Order::factory()->for($user)->create());

        $mail->assertSeeInHtml("Üye olarak her 10\u{00A0}TL’ye 1 puan kazandınız.");
        $mail->assertDontSeeInHtml('Üye üye');
    }

    public function test_the_english_points_e_mail_counts_the_rate_of_the_first_tier_as_one_point(): void
    {
        $user = $this->member(locale: 'en');
        $mail = new PointsEarned($user, 89, Order::factory()->for($user)->create());

        $mail->assertSeeInHtml("As a Member you earned 1 point per TRY\u{00A0}10.");
        $mail->assertDontSeeInHtml('1 points');
    }

    public function test_the_points_box_of_the_checkout_shows_the_word_once(): void
    {
        $first = Blade::render('<x-points-use :points="120" :value="1200" tier="Üye" form="cart-form" />');
        $silver = Blade::render('<x-points-use :points="120" :value="1200" tier="Gümüş" form="cart-form" />');

        $this->assertStringContainsString('</svg>Üye</span>', $first);
        $this->assertStringNotContainsString('Üye Üye', $first);
        $this->assertStringContainsString('</svg>Gümüş Üye</span>', $silver);
    }

    public function test_a_first_tier_the_shop_renamed_takes_the_word_again(): void
    {
        config(['loyalty.tiers.member.name' => 'Bronz']);

        $this->actingAs($this->member())->get(route('account'))->assertOk()
            ->assertSee('Bronz Üye · 120 puan');
    }
}
