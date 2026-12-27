<?php

namespace Tests\Feature\Blueprints;

use App\Enums\UserRole;
use App\Events\GiftCardResent;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\GiftCards\Pages\EditGiftCard;
use App\Filament\Resources\GiftCards\Pages\ListGiftCards;
use App\Filament\Resources\GiftCards\Pages\ViewGiftCard;
use App\Filament\Resources\GiftCards\RelationManagers\TransactionsRelationManager;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/gift-cards.md */
class GiftCardsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_there_is_no_create_page_and_no_delete(): void
    {
        $card = GiftCard::factory()->create();

        $this->assertSame(['index', 'view', 'edit'], array_keys(GiftCardResource::getPages()));
        $this->assertFalse(GiftCardResource::canCreate());
        $this->assertFalse(GiftCardResource::canDelete($card));
        $this->assertSame(5, (new \ReflectionClass(GiftCardResource::class))->getProperty('navigationSort')->getValue());
    }

    public function test_the_edit_form_has_only_the_recipient_and_the_expiry_and_checks_them(): void
    {
        $card = GiftCard::factory()->create();
        $page = fn () => Livewire::test(EditGiftCard::class, ['record' => $card->getKey()]);

        $page()->assertFormFieldExists('recipient_name')->assertFormFieldExists('recipient_email')->assertFormFieldExists('expires_at')
            ->assertFormFieldDoesNotExist('balance')->assertFormFieldDoesNotExist('initial_amount');
        $page()->fillForm(['recipient_email' => 'not-an-email'])->call('save')->assertHasFormErrors(['recipient_email' => 'email']);
        $page()->fillForm(['expires_at' => now()->subDay()->toDateString()])->call('save')->assertHasFormErrors(['expires_at']);
    }

    public function test_the_table_masks_the_code_and_the_page_shows_it_whole_and_never_the_token(): void
    {
        $card = GiftCard::factory()->create();

        $this->assertSame('•••• '.substr($card->code, -4), $card->masked_code);
        $this->assertListHas(ListGiftCards::class, columns: ['code', 'initial_amount', 'balance', 'recipient_name', 'expires_at', 'status', 'delivered_at'], filters: ['status', 'delivered_at', 'order_item_id'], rowActions: ['view', 'resend', 'toggle']);
        $this->get(GiftCardResource::getUrl('view', ['record' => $card]))->assertOk()->assertSee($card->code)->assertDontSee($card->token);
    }

    public function test_the_status_and_delivery_filters_sort_the_cards(): void
    {
        $usable = GiftCard::factory()->create();
        $spent = GiftCard::factory()->create(['balance' => 0]);
        $expired = GiftCard::factory()->expired()->create();
        $off = GiftCard::factory()->create(['is_active' => false]);

        Livewire::test(ListGiftCards::class)->filterTable('status', 'usable')->assertCanSeeTableRecords([$usable])->assertCanNotSeeTableRecords([$spent, $expired, $off]);
    }

    public function test_the_unsent_filter_finds_cards_without_a_delivery_date(): void
    {
        $sent = GiftCard::factory()->create();
        $unsent = GiftCard::factory()->create(['delivered_at' => null]);

        Livewire::test(ListGiftCards::class)->filterTable('delivered_at', false)->assertCanSeeTableRecords([$unsent])->assertCanNotSeeTableRecords([$sent]);
    }

    public function test_resend_is_offered_for_an_active_unexpired_card_and_takes_a_valid_email(): void
    {
        Event::fake([GiftCardResent::class]);
        $card = GiftCard::factory()->create(['delivered_at' => null]);
        $expired = GiftCard::factory()->expired()->create();
        $off = GiftCard::factory()->create(['is_active' => false]);

        Livewire::test(ListGiftCards::class)->assertTableActionVisible('resend', $card)->assertTableActionHidden('resend', $expired)->assertTableActionHidden('resend', $off);

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->callAction('resend', ['recipient_email' => ''])->assertHasActionErrors(['recipient_email' => 'required']);
        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->callAction('resend', ['recipient_email' => 'yeni@example.com']);

        $card->refresh();
        $this->assertSame('yeni@example.com', $card->recipient_email);
        $this->assertNotNull($card->delivered_at);
        $this->assertSame(1, $card->adminNotes()->count());
        Event::assertDispatched(GiftCardResent::class);
    }

    public function test_switching_a_card_off_and_on_needs_a_reason_and_writes_it_as_a_note(): void
    {
        $card = GiftCard::factory()->create();

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->callAction('toggle', ['reason' => ''])->assertHasActionErrors(['reason' => 'required']);
        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->callAction('toggle', ['reason' => 'Sahte sipariş.']);
        $this->assertFalse($card->fresh()->is_active);
        $this->assertStringContainsString('Sahte sipariş.', $card->adminNotes()->first()->body);

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->callAction('toggle', ['reason' => 'Yanlışlık.']);
        $this->assertTrue($card->fresh()->is_active);
    }

    public function test_support_resends_but_cannot_switch_off_or_edit(): void
    {
        $card = GiftCard::factory()->create();

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->assertActionVisible('resend')->assertActionHidden('toggle');
        $this->assertFalse(GiftCardResource::canEdit($card));
    }

    public function test_the_row_actions_call_works_from_the_list_too(): void
    {
        $card = GiftCard::factory()->create();

        Livewire::test(ListGiftCards::class)->callAction(TestAction::make('toggle')->table($card), ['reason' => 'Liste.']);
        $this->assertFalse($card->fresh()->is_active);
    }

    /** Model: satır 7. */
    public function test_the_model_has_the_documented_fields_notes_and_transactions(): void
    {
        foreach (['code', 'initial_amount', 'balance', 'expires_at', 'user_id', 'recipient_name', 'recipient_email', 'recipient_phone', 'sender_name', 'message', 'deliver_at', 'delivered_at', 'token', 'order_item_id', 'is_active'] as $column) {
            $this->assertTrue(Schema::hasColumn('gift_cards', $column), $column);
        }
        foreach (['amount', 'balance_after', 'order_id', 'note'] as $column) {
            $this->assertTrue(Schema::hasColumn('gift_card_transactions', $column), $column);
        }
        $card = GiftCard::factory()->create();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $card->code);
        $this->assertInstanceOf(MorphMany::class, $card->adminNotes());
    }

    /** Görüntüleme: satır 15 ve 21. */
    public function test_the_view_page_shows_the_card_the_recipient_and_the_four_states(): void
    {
        $card = GiftCard::factory()->create(['recipient_name' => 'Ayşe Demir', 'recipient_email' => 'ayse@example.com', 'sender_name' => 'Mehmet', 'delivered_at' => null]);

        $this->get(GiftCardResource::getUrl('view', ['record' => $card]))->assertOk()
            ->assertSeeText($card->code)->assertSeeText('Ayşe Demir')->assertSeeText('ayse@example.com')->assertSeeText('Mehmet')->assertSeeText('Gönderilmedi')
            ->assertSeeText('Kullanılabilir')->assertSeeText($card->message)->assertDontSee($card->token);

        $states = ['Kullanılabilir' => GiftCard::factory()->create(), 'Bakiyesi Bitti' => GiftCard::factory()->create(['balance' => 0]), 'Süresi Doldu' => GiftCard::factory()->expired()->create(), 'Devre Dışı' => GiftCard::factory()->create(['is_active' => false])];
        foreach ($states as $label => $one) {
            Livewire::test(ListGiftCards::class)->assertTableColumnFormattedStateSet('status', $label, $one);
        }
    }

    public function test_the_transactions_manager_is_read_only_and_the_notes_manager_exists(): void
    {
        $card = GiftCard::factory()->create();
        $tx = GiftCardTransaction::query()->create(['gift_card_id' => $card->getKey(), 'amount' => -5000, 'balance_after' => 45000, 'note' => 'Sipariş']);

        $manager = Livewire::test(TransactionsRelationManager::class, ['ownerRecord' => $card, 'pageClass' => ViewGiftCard::class]);
        $manager->assertCanSeeTableRecords([$tx]);
        $this->assertTrue($manager->instance()->isReadOnly());
        $this->assertContains(TransactionsRelationManager::class, GiftCardResource::getRelations());
    }

    /** Düzenleme: satır 40, 62; yönetici dışı kapalı. */
    public function test_a_changed_recipient_or_expiry_is_written_as_a_note_and_staff_other_than_admin_cannot_edit(): void
    {
        $card = GiftCard::factory()->create(['recipient_name' => 'Eski Ad']);

        Livewire::test(EditGiftCard::class, ['record' => $card->getKey()])->fillForm(['recipient_name' => 'Yeni Ad', 'recipient_email' => 'YENI@Example.com'])->call('save')->assertHasNoFormErrors();
        $card->refresh();
        $this->assertSame('yeni@example.com', $card->recipient_email);
        $this->assertStringContainsString('alıcı adı', $card->adminNotes()->first()->body);
        $this->assertSame(1, $card->adminNotes()->count());

        Livewire::test(EditGiftCard::class, ['record' => $card->getKey()])->fillForm(['recipient_name' => 'Yeni Ad'])->call('save');
        $this->assertSame(1, $card->adminNotes()->count());

        foreach ([UserRole::Support, UserRole::Editor] as $role) {
            $this->actingAsAdmin($role);
            $this->assertFalse(GiftCardResource::allows('update'));
        }
    }

    /** Tablo: satır 29. */
    public function test_the_code_is_found_whole_or_in_part_with_dashes_spaces_or_lower_case(): void
    {
        $card = GiftCard::factory()->create(['code' => 'HK7Q-2M9X-4PLD']);
        $other = GiftCard::factory()->create(['code' => 'ABCD-EFGH-JKLM']);

        foreach (['HK7Q-2M9X-4PLD', 'hk7q2m9x4pld', 'hk7q 2m9x', '2M9X', '4pld'] as $term) {
            Livewire::test(ListGiftCards::class)->searchTable($term)->assertCanSeeTableRecords([$card])->assertCanNotSeeTableRecords([$other]);
        }
    }

    public function test_the_table_shows_recipient_name_over_email_and_defaults_to_newest_first(): void
    {
        $old = GiftCard::factory()->create(['created_at' => now()->subDays(4), 'recipient_name' => 'Eski']);
        $new = GiftCard::factory()->create(['created_at' => now(), 'recipient_name' => 'Yeni', 'recipient_email' => 'yeni@example.com']);

        Livewire::test(ListGiftCards::class)->assertCanSeeTableRecords([$new, $old], inOrder: true)->assertSeeText('yeni@example.com')
            ->assertTableColumnExists('balance', fn ($column) => $column->getAlignment() !== null);
    }

    /** Eylemler: satır 37–39, 41. */
    public function test_resend_writes_the_old_and_new_address_and_the_event_carries_the_card(): void
    {
        Event::fake([GiftCardResent::class]);
        $card = GiftCard::factory()->create(['recipient_email' => 'eski@example.com', 'delivered_at' => null]);

        Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->callAction('resend', ['recipient_email' => 'YENI@example.com']);

        $note = $card->adminNotes()->first()->body;
        $this->assertStringContainsString('eski@example.com', $note);
        $this->assertStringContainsString('yeni@example.com', $note);
        Event::assertDispatched(GiftCardResent::class, fn (GiftCardResent $event): bool => $event->giftCard->is($card));
    }

    public function test_the_off_action_is_for_an_active_card_and_the_on_action_for_an_inactive_one_and_both_ask_to_confirm(): void
    {
        $on = GiftCard::factory()->create();
        $off = GiftCard::factory()->create(['is_active' => false]);

        $actions = fn (GiftCard $card) => Livewire::test(ViewGiftCard::class, ['record' => $card->getKey()])->instance()->getAction('toggle');
        $this->assertSame('Devre Dışı Bırak', $actions($on)->getLabel());
        $this->assertSame('Etkinleştir', $actions($off)->getLabel());
        $this->assertTrue($actions($on)->isConfirmationRequired());
        $this->assertTrue($actions($off)->isConfirmationRequired());
    }

    /** Yetki: satır 45, 61. */
    public function test_the_abilities_split_between_the_roles_as_documented(): void
    {
        $matrix = [
            'admin' => ['viewAny' => true, 'resend' => true, 'toggle' => true, 'update' => true],
            'support' => ['viewAny' => true, 'resend' => true, 'toggle' => false, 'update' => false],
            'editor' => ['viewAny' => false, 'resend' => false, 'toggle' => false, 'update' => false],
        ];
        foreach ($matrix as $role => $abilities) {
            $this->actingAsAdmin(UserRole::from($role));
            foreach ($abilities as $ability => $expected) {
                $this->assertSame($expected, GiftCardResource::allows($ability), "$role $ability");
            }
        }
    }
}
