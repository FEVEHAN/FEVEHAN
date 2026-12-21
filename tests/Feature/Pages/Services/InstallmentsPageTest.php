<?php

namespace Tests\Feature\Pages\Services;

use PHPUnit\Framework\Attributes\Test;

class InstallmentsPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_lists_the_card_programmes_and_the_worked_example(): void
    {
        $response = $this->get('/taksit-secenekleri/')->assertOk();

        $this->assertTitle($response, 'Taksit Seçenekleri');
        $response
            ->assertSee('<span class="stat-tile__value">2–3 taksit</span>', false)
            ->assertSee('<span class="stat-tile__value">9 taksit</span>', false)
            ->assertSee('<span class="stat-tile__value">6 program</span>', false)
            ->assertSee('id="t-kartprogramlarnagretaksi-caption"', false)
            ->assertSeeInOrder(['Bonus', 'World', 'Maximum', 'Axess', 'CardFinans', 'Paraf'])
            ->assertSee(money(125000).' İçin Örnek Ödeme Planı')
            ->assertSeeInOrder(['Tek Çekim', '2 Taksit', '625,00', '3 Taksit', '416,67', '6 Taksit', '220,83', '1.325,00', '9 Taksit', '151,81', '1.366,25']);
    }

    #[Test]
    public function the_programmes_and_rates_come_from_config(): void
    {
        /* The counts and rates the checkout charges are the single source (config/payments.php). */
        config(['payments.installments' => [1 => 0, 2 => 0, 3 => 0, 12 => 10]]);
        config(['shop.installments' => [
            'free' => [2, 3],
            'max' => 12,
            'rates' => [1 => 0, 12 => 10],
            'example' => 100000,
            'programs' => [['name' => 'Örnek Kart', 'free' => [2, 3], 'extra' => [12]]],
        ]]);

        $this->get('/taksit-secenekleri/')
            ->assertOk()
            ->assertSee('<span class="stat-tile__value">12 taksit</span>', false)
            ->assertSee('<span class="stat-tile__value">1 program</span>', false)
            ->assertSee('Örnek Kart')
            ->assertDontSee('CardFinans')
            ->assertSee(money(100000).' İçin Örnek Ödeme Planı')
            ->assertSee('91,67')
            ->assertSee('1.100,00');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/instalments/')->assertOk();

        $this->assertTitle($response, 'Instalment Options');
        $response->assertSee(money(41667, true, 'en'))->assertSee('Card Programmes');
    }
}
