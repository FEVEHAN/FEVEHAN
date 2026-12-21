<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\CorporateQuotes\Pages\ListCorporateQuotes;
use App\Filament\Resources\CorporateQuotes\Pages\ViewCorporateQuote;
use App\Models\CorporateQuote;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class CorporateQuoteResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_sees_the_quote_with_its_tier_and_budget(): void
    {
        $this->actingAsAdmin();
        $quote = CorporateQuote::factory()->create([
            'company' => 'Örnek Lojistik AŞ',
            'quantity' => 60,
            'budget_per_person' => 120000,
            'products' => ['candle', 'gift_card'],
        ]);

        $this->get(CorporateQuoteResource::getUrl('index'))
            ->assertOk()
            ->assertSee($quote->number)
            ->assertSee('Örnek Lojistik AŞ');

        $this->get(CorporateQuoteResource::getUrl('view', ['record' => $quote]))
            ->assertOk()
            ->assertSee('%15 indirim · 7 gün hazırlık')
            ->assertSee('1.200,00')
            ->assertSee('72.000,00')
            ->assertSee('Kokulu Mum')
            ->assertSee('Hediye Kartı');
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $quote = CorporateQuote::factory()->create();

        $this->actingAsCustomer();
        $this->get(CorporateQuoteResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(CorporateQuoteResource::getUrl('view', ['record' => $quote]))->assertForbidden();
    }

    public function test_support_answers_a_quote_from_the_list(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $quote = CorporateQuote::factory()->create();

        Livewire::test(ListCorporateQuotes::class)
            ->callAction(TestAction::make('answerRequest')->table($quote), data: ['summary' => ''])
            ->assertHasNoActionErrors();

        $quote->refresh();
        $this->assertSame(RequestStatus::Answered, $quote->status);
        $this->assertNotNull($quote->answered_at);
    }

    public function test_tier_filter_keeps_the_quantities_of_the_tier(): void
    {
        $this->actingAsAdmin();
        $small = CorporateQuote::factory()->create(['quantity' => 30]);
        $large = CorporateQuote::factory()->create(['quantity' => 150]);

        Livewire::test(ListCorporateQuotes::class)
            ->filterTable('tier', '100')
            ->assertCanSeeTableRecords([$large])
            ->assertCanNotSeeTableRecords([$small]);
    }

    public function test_support_does_not_see_the_ip_address(): void
    {
        $quote = CorporateQuote::factory()->create(['ip_address' => '203.0.113.7']);

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewCorporateQuote::class, ['record' => $quote->getRouteKey()])
            ->assertDontSee('203.0.113.7');

        $this->actingAsAdmin();
        Livewire::test(ViewCorporateQuote::class, ['record' => $quote->getRouteKey()])
            ->assertSee('203.0.113.7');
    }
}
