<?php

namespace Tests\Feature\Pages\Checkout;

use App\Domain\Payments\Gateways\IyzicoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The card's programme and the instalment counts it allows, from its first digits. */
class CardProgramTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_digits_name_the_programme_and_its_counts(): void
    {
        $this->getJson(route('card-program', ['bin' => '411111']))
            ->assertOk()
            ->assertExactJson(['program' => 'Banka kartı · Garanti BBVA', 'counts' => [1]]);

        $this->getJson(route('card-program', ['bin' => '424242']))
            ->assertOk()
            ->assertJson(['program' => 'Bonus kart · Garanti BBVA', 'counts' => [1, 2, 3, 6, 9]]);

        $this->getJson(route('card-program', ['bin' => '300000']))->assertOk()->assertExactJson(['program' => null, 'counts' => null]);
    }

    public function test_only_a_bin_is_accepted_never_a_card_number(): void
    {
        $this->getJson(route('card-program', ['bin' => '4242424242424242']))->assertNotFound();
        $this->getJson(route('card-program', ['bin' => '4242']))->assertNotFound();
        $this->getJson(route('card-program', ['bin' => '']))->assertNotFound();
    }

    public function test_the_checkout_card_panel_carries_the_endpoint(): void
    {
        $this->get(route('checkout'))->assertRedirect();
        $this->post(route('cart.update'), []);

        $view = $this->view('components.checkout.payment', ['total' => 10000]);

        $view->assertSee('data-bin-url="'.route('card-program').'"', false);
    }

    public function test_iyzico_reads_the_programme_from_its_installment_answer(): void
    {
        config(['shop.payment.iyzico' => ['api_key' => 'k', 'secret_key' => 's', 'base_url' => 'https://sandbox-api.iyzipay.com']]);
        Http::fake(['*/payment/iyzipos/installment' => Http::response([
            'status' => 'success',
            'installmentDetails' => [[
                'bankName' => 'Garanti Bankası',
                'cardType' => 'CREDIT_CARD',
                'cardFamilyName' => 'Bonus',
                'installmentPrices' => [['installmentNumber' => 1], ['installmentNumber' => 2], ['installmentNumber' => 3]],
            ]],
        ])]);

        $program = app(IyzicoGateway::class)->cardProgram('552608');

        $this->assertSame('Bonus kart · Garanti Bankası', $program?->name);
        $this->assertSame([1, 2, 3], $program?->counts);
    }

    public function test_a_refused_iyzico_query_tells_nothing(): void
    {
        config(['shop.payment.iyzico' => ['api_key' => 'k', 'secret_key' => 's', 'base_url' => 'https://sandbox-api.iyzipay.com']]);
        Http::fake(['*/payment/iyzipos/installment' => Http::response(['status' => 'failure', 'errorCode' => '1'])]);

        $this->assertNull(app(IyzicoGateway::class)->cardProgram('552608'));
    }
}
