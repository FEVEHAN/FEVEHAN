<?php

namespace Tests\Feature\Security;

use App\Domain\Payments\Gateways\FakeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class FakeBankPageTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function signedQuery(): array
    {
        $fields = [
            'payment' => '1', 'status' => 'approved', 'amount' => '10000', 'installments' => '1',
            'brand' => 'Visa', 'last4' => '4242', 'card_token' => '',
        ];

        return $fields + ['signature' => FakeGateway::sign($fields), 'return' => url('odeme/3d-secure/donus/fake/')];
    }

    public function test_the_page_offers_to_approve_or_refuse(): void
    {
        config(['payments.fake.bank_page' => true]);

        $this->get(route('dev.fake-bank', $this->signedQuery()))
            ->assertOk()
            ->assertSee('Ödemeyi Onayla')
            ->assertSee('Kartı Reddet');
    }

    public function test_it_is_closed_when_off_unsigned_or_pointed_elsewhere(): void
    {
        config(['payments.fake.bank_page' => false]);
        $this->get(route('dev.fake-bank', $this->signedQuery()))->assertNotFound();

        config(['payments.fake.bank_page' => true]);
        $this->get(route('dev.fake-bank', ['amount' => '1'] + $this->signedQuery()))->assertNotFound();
        $this->get(route('dev.fake-bank', ['return' => 'https://example.com/x'] + $this->signedQuery()))->assertNotFound();
    }

    /** Both forms post fields the gateway accepts as signed. */
    public function test_each_answer_is_signed_for_the_gateway(): void
    {
        config(['payments.fake.bank_page' => true]);
        $page = $this->get(route('dev.fake-bank', $this->signedQuery()));

        foreach (['approve' => true, 'decline' => false] as $form => $successful) {
            $result = app(FakeGateway::class)->complete(Request::create('/', 'POST', $page->viewData($form)));

            $this->assertSame($successful, $result->successful);
        }
    }
}
