<?php

namespace Tests\Feature\Admin\Sales;

use App\Domain\Notifications\Sms\SendSms;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Events\GiftCardResent;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\GiftCards\Pages\EditGiftCard;
use App\Filament\Resources\GiftCards\Pages\ListGiftCards;
use App\Filament\Resources\GiftCards\Pages\ViewGiftCard;
use App\Mail\GiftCardReceived;
use App\Mail\GiftCardSent;
use App\Models\AdminNote;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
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

    /**
     * A 500 TL card bought for somebody else, to go out in three days.
     *
     * @param  array<string, mixed>  $order
     * @param  array<string, mixed>  $card
     */
    private function waitingCard(array $order = [], array $card = []): GiftCard
    {
        $item = OrderItem::factory()->for(Order::factory()->create(['email' => 'elif@example.com', ...$order]))->create(['unit_price' => 50000]);

        return GiftCard::factory()->create([
            'order_item_id' => $item->id, 'recipient_email' => 'zeynep@example.com', 'recipient_phone' => '+905334445566',
            'deliver_at' => now()->addDays(3)->setTime(10, 0), 'delivered_at' => null, ...$card,
        ]);
    }

    public function test_a_card_waiting_for_its_day_is_sent_now_once_with_the_sms_and_the_buyers_email(): void
    {
        Mail::fake();
        Queue::fake([SendSms::class]);
        $this->actingAsAdmin();
        $card = $this->waitingCard();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->assertActionHasLabel('resend', 'Şimdi Gönder')
            ->assertActionHidden('reissue')
            ->mountAction('resend')
            ->assertMountedActionModalSee('Kart '.date_text($card->deliver_at, 'long').' günü gönderilecek.')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertActionHasLabel('resend', 'Yeniden Gönder')
            ->assertActionVisible('reissue');

        $this->travel(4)->days();
        $this->artisan('automations:gift-cards')->assertSuccessful();

        Mail::assertQueued(GiftCardReceived::class, 1);
        Mail::assertQueued(GiftCardSent::class, fn (GiftCardSent $mail): bool => $mail->hasTo('elif@example.com'));
        Queue::assertPushed(SendSms::class, 1);
        $this->assertSame('Kart zeynep@example.com adresine gönderildi.', $card->adminNotes()->sole()->body);
    }

    public function test_the_send_day_of_a_waiting_card_is_moved_and_the_change_is_noted(): void
    {
        $this->actingAsAdmin();
        $card = $this->waitingCard();
        $day = now()->addDays(10)->toDateString();

        Livewire::test(EditGiftCard::class, ['record' => $card->getKey()])
            ->fillForm(['deliver_at' => now()->subDay()->toDateString()])
            ->call('save')
            ->assertHasFormErrors(['deliver_at'])
            ->fillForm(['deliver_at' => $day])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($day.' 10:00:00', $card->refresh()->deliver_at->toDateTimeString());
        $this->assertSame('Kart düzenlendi: gönderim tarihi.', $card->adminNotes()->sole()->body);

        $card->forceFill(['delivered_at' => now()])->save();
        Livewire::test(EditGiftCard::class, ['record' => $card->getKey()])->assertFormFieldHidden('deliver_at');
    }

    public function test_a_card_whose_order_is_not_paid_waits_for_the_payment_and_opens_by_no_button(): void
    {
        $this->actingAsAdmin();
        $unpaid = $this->waitingCard(['status' => OrderStatus::PendingPayment, 'payment_method' => 'bank_transfer', 'payment_status' => 'pending', 'paid_at' => null], ['is_active' => false]);
        $off = $this->waitingCard(card: ['is_active' => false]);

        $page = Livewire::test(ViewGiftCard::class, ['record' => $unpaid->getKey()])->assertSee('Ödeme Bekleniyor');

        foreach (['resend', 'reissue', 'refund', 'toggle'] as $action) {
            $page->assertActionHidden($action);
        }

        Livewire::test(ViewGiftCard::class, ['record' => $off->getKey()])->assertSee('Devre Dışı')->assertActionVisible('toggle');
        Livewire::test(ListGiftCards::class)
            ->filterTable('status', 'unpaid')
            ->assertCanSeeTableRecords([$unpaid])
            ->assertCanNotSeeTableRecords([$off])
            ->filterTable('status', 'inactive')
            ->assertCanSeeTableRecords([$off])
            ->assertCanNotSeeTableRecords([$unpaid]);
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

    public function test_renewing_the_code_keeps_the_balance_closes_the_old_code_and_sends_the_new_one(): void
    {
        Event::fake([GiftCardResent::class]);
        $admin = $this->actingAsAdmin();
        $card = GiftCard::factory()->partlySpent(32000)->create([
            'code' => 'HK7Q-2M9X-4PLD',
            'recipient_email' => 'eski@fevehan.com',
            'is_active' => false,
        ]);
        $oldToken = $card->token;
        $lastDay = $card->expires_at->toDateString();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->callAction('reissue', data: ['recipient_email' => 'Yeni@Fevehan.com', 'reason' => 'Kod kayboldu.'])
            ->assertHasNoFormErrors();

        $card->refresh();
        $this->assertNotSame('HK7Q-2M9X-4PLD', $card->code);
        $this->assertNotNull(GiftCard::normalizeCode($card->code));
        $this->assertNotSame($oldToken, $card->token);
        $this->assertSame(32000, $card->balance);
        $this->assertSame(50000, $card->initial_amount);
        $this->assertSame($lastDay, $card->expires_at->toDateString());
        $this->assertTrue($card->is_active);
        $this->assertSame('yeni@fevehan.com', $card->recipient_email);
        $this->assertFalse(GiftCard::query()->forCode('HK7Q-2M9X-4PLD')->exists());

        $movement = $card->transactions()->reorder()->latest('id')->firstOrFail();
        $this->assertSame(0, $movement->amount);
        $this->assertSame(32000, $movement->balance_after);
        $this->assertSame('Kod yenilendi', $movement->translate('note', 'tr'));

        $note = AdminNote::query()->where('notable_id', $card->getKey())->where('user_id', $admin->getKey())->value('body');
        $this->assertStringContainsString('HK7Q-2M9X-4PLD', $note);
        $this->assertStringContainsString('Kod kayboldu.', $note);

        Event::assertDispatched(GiftCardResent::class, fn (GiftCardResent $event): bool => $event->giftCard->is($card) && $event->giftCard->code === $card->code);
    }

    public function test_renewing_the_code_asks_for_an_address_and_a_reason(): void
    {
        Event::fake([GiftCardResent::class]);
        $this->actingAsAdmin();
        $card = GiftCard::factory()->create(['code' => 'HK7Q-2M9X-4PLD']);

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->callAction('reissue', data: ['recipient_email' => 'adres-degil', 'reason' => ''])
            ->assertHasFormErrors(['recipient_email' => 'email', 'reason' => 'required']);

        $this->assertSame('HK7Q-2M9X-4PLD', $card->refresh()->code);
        Event::assertNotDispatched(GiftCardResent::class);
    }

    public function test_the_code_is_renewed_only_by_an_admin_and_only_while_the_card_has_a_balance_and_time(): void
    {
        $spent = GiftCard::factory()->create(['balance' => 0]);
        $expired = GiftCard::factory()->expired()->create();
        $usable = GiftCard::factory()->create();

        $this->actingAsAdmin();
        Livewire::test(ViewGiftCard::class, ['record' => $usable->getKey()])->assertActionVisible('reissue');
        Livewire::test(ViewGiftCard::class, ['record' => $spent->getKey()])->assertActionHidden('reissue');
        Livewire::test(ViewGiftCard::class, ['record' => $expired->getKey()])->assertActionHidden('reissue');

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewGiftCard::class, ['record' => $usable->getKey()])->assertActionHidden('reissue');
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

    /** A 500 TL card bought in a delivered, paid order together with a candle of 1.250 TL. */
    private function boughtCard(int $balance = 50000): GiftCard
    {
        $order = Order::factory()->delivered()->create(['subtotal' => 175000, 'shipping_total' => 0, 'grand_total' => 175000]);
        OrderItem::factory()->for($order)->create(['unit_price' => 125000]);
        $variant = ProductVariant::factory()->for(Product::factory()->state(['type' => ProductType::GiftCard]))->create(['price' => 50000]);
        $line = OrderItem::factory()->for($order)->create(['product_variant_id' => $variant->id, 'unit_price' => 50000]);
        Payment::factory()->for($order)->create(['provider' => 'fake', 'amount' => 175000]);

        return GiftCard::factory()->create(['order_item_id' => $line->id, 'balance' => $balance]);
    }

    public function test_the_price_of_an_unused_card_goes_back_and_the_card_stays_closed(): void
    {
        $this->actingAsAdmin();
        $card = $this->boughtCard();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->mountAction('refund')
            ->assertMountedActionModalSee('Müşteriye '.money(50000).' iade edilir: Visa •••• 4242.')
            ->setActionData(['reason' => 'Müşteri vazgeçti.'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertSee('Kapatıldı')
            ->assertActionHidden('refund')
            ->assertActionHidden('toggle')
            ->assertActionHidden('reissue')
            ->assertActionHidden('resend');

        $card->refresh();
        $this->assertNotNull($card->closed_at);
        $this->assertSame(0, $card->balance);
        $movement = $card->transactions()->sole();
        $this->assertSame([-50000, 0, null], [$movement->amount, $movement->balance_after, $movement->order_id]);
        $this->assertSame('Kart kapatıldı ('.$card->orderItem->order->number.')', $movement->note);
        $this->assertSame(OrderStatus::PartiallyReturned, $card->orderItem->order->status);
        $this->assertDatabaseHas('payment_refunds', ['amount' => 50000, 'status' => 'done']);
        $this->assertDatabaseHas('admin_notes', ['notable_id' => $card->id, 'body' => 'Kartın bedeli iade edildi, kart kapatıldı: Müşteri vazgeçti.']);

        Livewire::test(ListGiftCards::class)
            ->filterTable('status', 'closed')
            ->assertCanSeeTableRecords([$card])
            ->filterTable('status', 'inactive')
            ->assertCanNotSeeTableRecords([$card]);
    }

    public function test_a_card_somebody_spent_from_is_not_refunded_and_support_refunds_none(): void
    {
        $this->actingAsAdmin();
        Livewire::test(ViewGiftCard::class, ['record' => $this->boughtCard(balance: 30000)->getKey()])->assertActionHidden('refund');

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewGiftCard::class, ['record' => $this->boughtCard()->getKey()])->assertActionHidden('refund');
    }

    public function test_an_expired_card_is_not_resent(): void
    {
        $this->actingAsAdmin();
        $card = GiftCard::factory()->expired()->create();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])
            ->assertActionHidden('resend');
    }
}
