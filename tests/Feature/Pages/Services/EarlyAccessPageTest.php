<?php

namespace Tests\Feature\Pages\Services;

use App\Enums\LoyaltyTier;
use App\Models\LoyaltyAccount;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\Test;

/**
 * Early access: the collection from the "early_access" setting, Gold opening
 * config('loyalty.early_access_hours') before everyone; a member sees their
 * own tier and the way to Gold, a guest an invitation to sign in and an
 * e-mail field on the reminder.
 */
class EarlyAccessPageTest extends ServicesPageTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-12-18 12:00');
    }

    #[Test]
    public function a_guest_sees_the_openings_and_an_invitation(): void
    {
        $response = $this->get('/erken-erisim/')->assertOk();

        $this->assertTitle($response, 'Erken Erişim: Kış Koleksiyonu');
        $response
            ->assertSee('Altın üyeler yeni kokuları herkesten 48 saat önce alır. Koleksiyon herkese 2 Ocak 2027’de açılır.', false)
            ->assertSeeInOrder(['Altın Üyeler', '31 Aralık 2026, 10:00', 'Herkes', '2 Ocak 2027, 10:00', 'Ön Siparişler Kargoda', '12 Ocak 2027'])
            ->assertSee('data-state="current"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('loyalty-program').'"', false)
            ->assertDontSee('progress__bar', false)
            ->assertSee('action="'.route('early-access.store').'"', false)
            ->assertSee('id="ea-email"', false)
            ->assertSee('autocomplete="email"', false)
            ->assertSee('name="notify" value="winter-2027"', false)
            ->assertSee('Kış Bahçesi')
            ->assertSee('İlk Kar')
            ->assertSee('14 gün içinde iade, her siparişte olduğu gibi.');
    }

    #[Test]
    public function a_silver_member_sees_the_way_to_gold(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->for($user)->create(['tier' => LoyaltyTier::Silver, 'spend_12m' => 524000]);

        $this->actingAs($user)
            ->get('/erken-erisim/')
            ->assertOk()
            ->assertSee('Gümüş Üye')
            ->assertSee('max="7500" value="5240"', false)
            ->assertSee('%70')
            ->assertSee('Altın üyeliğe '.money(226000).' harcama kaldı. Koleksiyonu 2 Ocak’ta herkesle birlikte alabilirsiniz.', false)
            ->assertSee('href="'.route('points').'"', false)
            ->assertDontSee('id="ea-email"', false);
    }

    #[Test]
    public function a_gold_member_sees_they_can_buy_early(): void
    {
        $user = User::factory()->create();
        LoyaltyAccount::factory()->gold()->for($user)->create();

        $this->actingAs($user)
            ->get('/erken-erisim/')
            ->assertOk()
            ->assertSee('Altın Üye')
            ->assertSee('Altın üyesiniz: koleksiyonu 31 Aralık 2026, 10:00 itibarıyla herkesten 48 saat önce alabilirsiniz.')
            ->assertDontSee('progress__bar', false);
    }

    #[Test]
    public function the_reminder_shows_the_status_after_a_submission(): void
    {
        $this->withSession(['status' => 'Satış başladığında ad@fevehan.com adresine tek bir e-posta göndereceğiz.'])
            ->get('/erken-erisim/')
            ->assertOk()
            ->assertSee('alert--success', false)
            ->assertSee('Satış başladığında ad@fevehan.com adresine tek bir e-posta göndereceğiz.');
    }

    #[Test]
    public function the_collection_and_the_hours_follow_the_setting_and_the_config(): void
    {
        config(['loyalty.early_access_hours' => 24]);
        Setting::put('early_access', [
            'name' => ['tr' => 'Bahar Koleksiyonu', 'en' => 'Spring Collection'],
            'opens_at' => '2027-03-01 09:00',
            'products' => ['ilk-kar'],
            'ships_at' => null,
            'notify' => 'spring-2027',
        ]);

        $this->get('/erken-erisim/')
            ->assertOk()
            ->assertSee('Erken Erişim: Bahar Koleksiyonu')
            ->assertSee('28 Şubat 2027, 09:00')
            ->assertSee('herkesten 24 saat önce alır', false)
            ->assertSee('value="spring-2027"', false)
            ->assertDontSee('Ön Siparişler Kargoda')
            ->assertDontSee('Kış Bahçesi');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/early-access/')->assertOk();

        $response->assertSee('Winter Collection')->assertSee(__('Sizin Durumunuz', [], 'en'))->assertSee(__('Koleksiyondaki Ürünler', [], 'en'));
    }
}
