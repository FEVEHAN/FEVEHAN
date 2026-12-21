<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\UserRole;
use App\Events\GiftCardResent;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\GiftCards\Pages\EditGiftCard;
use App\Filament\Resources\GiftCards\Pages\ListGiftCards;
use App\Filament\Resources\GiftCards\Pages\ViewGiftCard;
use App\Models\AdminNote;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class GiftCardResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_list_masks_the_code_and_the_page_shows_it(): void
    {
        $this->actingAsAdmin();
        $card = GiftCard::factory()->partlySpent(25000)->create(['code' => 'HK7Q-2M9X-4PLD']);
        GiftCardTransaction::factory()->for($card)->create(['amount' => 50000, 'balance_after' => 50000]);

        $this->get(GiftCardResource::getUrl('index'))
            ->assertOk()
            ->assertSee('•••• 4PLD')
            ->assertDontSee('HK7Q-2M9X-4PLD');

        $this->get(GiftCardResource::getUrl('view', ['record' => $card]))
            ->assertOk()
            ->assertSee('HK7Q-2M9X-4PLD')
            ->assertSee('250,00');
    }

    public function test_the_full_code_finds_the_card(): void
    {
        $this->actingAsAdmin();
        $card = GiftCard::factory()->create(['code' => 'HK7Q-2M9X-4PLD']);
        $other = GiftCard::factory()->create();

        Livewire::test(ListGiftCards::class)
            ->searchTable('hk7q 2m9x4pld')
            ->assertCanSeeTableRecords([$card])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $this->actingAsCustomer();
        $this->get(GiftCardResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(GiftCardResource::getUrl('index'))->assertForbidden();
    }

    public function test_resending_dispatches_the_event_and_records_the_new_address(): void
    {
        Event::fake([GiftCardResent::class]);
        $admin = $this->actingAsAdmin();
        $card = GiftCard::factory()->create(['recipient_email' => 'eski@fevehan.com', 'delivered_at' => null]);

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->callAction('resend', data: ['recipient_email' => 'Yeni@Fevehan.com'])
            ->assertHasNoFormErrors();

        $card->refresh();
        $this->assertSame('yeni@fevehan.com', $card->recipient_email);
        $this->assertNotNull($card->delivered_at);
        $this->assertTrue(AdminNote::query()
            ->where('notable_type', $card->getMorphClass())
            ->where('notable_id', $card->getKey())
            ->where('user_id', $admin->getKey())
            ->exists());

        Event::assertDispatched(GiftCardResent::class, fn (GiftCardResent $event): bool => $event->giftCard->is($card));
    }

    public function test_support_may_resend_but_not_switch_a_card_off(): void
    {
        Event::fake([GiftCardResent::class]);
        $this->actingAsAdmin(UserRole::Support);
        $card = GiftCard::factory()->create();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->assertActionVisible('resend')
            ->assertActionHidden('toggle')
            ->assertActionHidden('edit');

        $this->get(GiftCardResource::getUrl('edit', ['record' => $card]))->assertForbidden();
    }

    public function test_switching_a_card_off_keeps_the_reason(): void
    {
        $this->actingAsAdmin();
        $card = GiftCard::factory()->create();

        Livewire::test(ListGiftCards::class)
            ->callAction(TestAction::make('toggle')->table($card), data: ['reason' => 'Kart sahibi kaybolduğunu bildirdi.'])
            ->assertHasNoFormErrors();

        $this->assertFalse($card->refresh()->is_active);
        $this->assertSame(
            'Kart devre dışı bırakıldı: Kart sahibi kaybolduğunu bildirdi.',
            AdminNote::query()->where('notable_id', $card->getKey())->value('body'),
        );
    }

    public function test_admin_edits_the_recipient_and_the_change_is_noted(): void
    {
        $this->actingAsAdmin();
        $card = GiftCard::factory()->create(['recipient_name' => 'Ayşe Kaya', 'balance' => 50000]);

        $this->get(GiftCardResource::getUrl('edit', ['record' => $card]))->assertOk();

        Livewire::test(EditGiftCard::class, ['record' => $card->getKey()])
            ->fillForm(['recipient_name' => 'Ayşe Demir', 'recipient_email' => 'AYSE@fevehan.com'])
            ->call('save')
            ->assertHasNoFormErrors();

        $card->refresh();
        $this->assertSame('Ayşe Demir', $card->recipient_name);
        $this->assertSame('ayse@fevehan.com', $card->recipient_email);
        $this->assertSame(50000, $card->balance);
        $this->assertTrue(AdminNote::query()->where('notable_id', $card->getKey())->exists());
    }

    public function test_an_expired_card_is_not_resent(): void
    {
        $this->actingAsAdmin();
        $card = GiftCard::factory()->expired()->create();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->assertActionHidden('resend');
    }
}
