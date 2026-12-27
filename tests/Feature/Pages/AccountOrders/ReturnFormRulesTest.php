<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\ReturnRequested;
use App\Models\ActivityLog;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Rules\Iban;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/**
 * Two rules of the return form that follow the distance sales contract:
 * a room spray comes back only with the customer's statement that its
 * packaging is unopened, and an order paid by transfer or at the door
 * names the bank account its money goes back to.
 */
class ReturnFormRulesTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    private const IBAN = 'TR33 0006 1005 1978 6457 8413 26';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Event::fake([ReturnRequested::class]);
    }

    /**
     * A delivered, paid order of one line.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, OrderItem}
     */
    private function order(array $attributes = [], bool $spray = false): array
    {
        $order = Order::factory()->delivered()->create($attributes);
        $product = $spray ? Product::factory()->roomSpray()->create() : Product::factory()->create();
        $item = OrderItem::factory()->for($order)->create(['product_variant_id' => ProductVariant::factory()->for($product)->create()->id]);
        Payment::factory()->for($order)->create(['status' => PaymentStatus::Paid, 'amount' => $order->grand_total, 'refunded_amount' => 0, 'method' => $order->payment_method]);

        return [$order, $item];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function form(Order $order, OrderItem $item, array $fields = []): array
    {
        return ['order' => $order->number, 'items' => [$item->id], 'return_method' => 'drop_off', 'refund_method' => 'original', ...$fields];
    }

    public function test_a_room_spray_line_asks_for_the_unopened_statement(): void
    {
        [$order, $item] = $this->order(spray: true);

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()
            ->assertSee('name="unopened['.$item->id.']"', false)
            ->assertSee('Ambalajı açılmadı.')
            ->assertSee('Oda spreyi yalnızca ambalajı açılmadıysa iade edilir.')
            ->assertSee('Ambalajı açılmış oda spreyleri hijyen nedeniyle iade alınamaz.');
    }

    public function test_a_room_spray_is_not_returned_without_the_statement(): void
    {
        [$order, $item] = $this->order(spray: true);

        $this->actingAs($order->user)->from(route('return-request', $order))
            ->post(route('return-request.store', $order), $this->form($order, $item))
            ->assertRedirect(route('return-request', $order))
            ->assertSessionHasErrors('unopened.'.$item->id);

        $this->assertSame(0, ReturnRequest::query()->count());
    }

    public function test_an_unopened_room_spray_is_returned_online_and_the_statement_is_kept(): void
    {
        [$order, $item] = $this->order(spray: true);

        $this->actingAs($order->user)
            ->post(route('return-request.store', $order), $this->form($order, $item, ['unopened' => [$item->id => '1']]))
            ->assertStatus(303);

        $this->assertDatabaseHas('return_items', ['order_item_id' => $item->id, 'unopened' => true]);
    }

    public function test_another_product_needs_no_statement(): void
    {
        [$order, $item] = $this->order();

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()->assertDontSee('name="unopened[', false);
        $this->actingAs($order->user)->post(route('return-request.store', $order), $this->form($order, $item))->assertStatus(303);

        $this->assertDatabaseHas('return_items', ['order_item_id' => $item->id, 'unopened' => false]);
    }

    public function test_a_gift_receipt_does_not_offer_a_room_spray(): void
    {
        [$order, $item] = $this->order(spray: true);
        $receipt = GiftReceipt::factory()->for($order)->create(['items' => [['order_item_id' => $item->id, 'quantity' => 1]]]);

        $this->get($receipt->viewUrl('tr'))->assertOk();
        $this->get(route('gift-return', ['mode' => 'credit']))->assertOk()->assertDontSee('name="items[]" value="'.$item->id.'"', false);
    }

    public function test_a_card_order_is_not_asked_for_an_account(): void
    {
        [$order, $item] = $this->order();

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()->assertDontSee('name="refund_iban"', false);
        $this->actingAs($order->user)->post(route('return-request.store', $order), $this->form($order, $item))->assertStatus(303);

        $this->assertNull(ReturnRequest::query()->sole()->refund_iban);
    }

    public function test_a_transfer_order_must_name_the_account_its_money_goes_back_to(): void
    {
        [$order, $item] = $this->order(['payment_method' => PaymentMethod::BankTransfer]);

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()
            ->assertSee('name="refund_iban"', false)
            ->assertSee('name="refund_account_holder"', false);

        $this->actingAs($order->user)->from(route('return-request', $order))
            ->post(route('return-request.store', $order), $this->form($order, $item))
            ->assertSessionHasErrors(['refund_iban', 'refund_account_holder']);

        $this->actingAs($order->user)->from(route('return-request', $order))
            ->post(route('return-request.store', $order), $this->form($order, $item, ['refund_iban' => 'TR33 0006 1005 1978 6457 8413 27', 'refund_account_holder' => 'Elif Demir']))
            ->assertSessionHasErrors('refund_iban')
            ->assertSessionDoesntHaveErrors('refund_account_holder');

        $this->assertSame(0, ReturnRequest::query()->count());
    }

    public function test_the_account_is_kept_encrypted_and_out_of_the_activity_log(): void
    {
        [$order, $item] = $this->order(['payment_method' => PaymentMethod::CashOnDelivery]);

        $this->actingAs($order->user)
            ->post(route('return-request.store', $order), $this->form($order, $item, ['refund_iban' => mb_strtolower(self::IBAN), 'refund_account_holder' => ' Elif Demir ']))
            ->assertStatus(303);

        $return = ReturnRequest::query()->sole();
        $this->assertSame('TR330006100519786457841326', $return->refund_iban);
        $this->assertSame('Elif Demir', $return->refund_account_holder);

        $stored = DB::table('returns')->where('id', $return->id)->first();
        $this->assertStringNotContainsString('TR33', (string) $stored->refund_iban);
        $this->assertStringNotContainsString('Elif', (string) $stored->refund_account_holder);
        $this->assertArrayNotHasKey('refund_iban', $return->toArray());
        $this->assertSame(0, ActivityLog::query()->where('changes', 'like', '%TR33%')->count());
    }

    public function test_an_order_a_gift_card_paid_goes_back_to_the_card_and_asks_for_no_account(): void
    {
        [$order] = $this->order(['payment_method' => PaymentMethod::BankTransfer, 'subtotal' => 125000, 'shipping_total' => 0, 'grand_total' => 125000, 'gift_card_total' => 125000]);
        $order->payments()->update(['provider' => 'balance', 'amount' => 0]);
        $card = GiftCard::factory()->create(['initial_amount' => 200000, 'balance' => 75000]);
        GiftCardTransaction::factory()->for($card)->create(['order_id' => $order->id, 'amount' => -125000, 'balance_after' => 75000]);

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()
            ->assertSee('Hediye Kartıma Geri Yükleme')
            ->assertSee('Hediye kartıyla ödediğiniz '.money(125000).' hediye kartı bakiyesi olarak döner.')
            ->assertDontSee('name="refund_iban"', false);
    }

    public function test_the_amounts_follow_the_chosen_units(): void
    {
        [$order, $item] = $this->order(['subtotal' => 200000, 'shipping_total' => 0, 'grand_total' => 200000]);
        $item->update(['quantity' => 2, 'unit_price' => 100000, 'line_total' => 200000]);
        $asked = fn (array $query): TestResponse => $this->actingAs($order->user)->get(route('return-request', $order).'?'.http_build_query(['summary' => 1, ...$query]))->assertOk();

        $asked(['items' => [$item->id], 'quantities' => [$item->id => 1]])
            ->assertSeeInOrder(['id="return-summary"', '1 Ürün', 'İade Edilecek', money(100000)], false);
        $asked(['items' => [$item->id], 'quantities' => [$item->id => 2]])
            ->assertSeeInOrder(['id="return-summary"', '2 Ürün', 'İade Edilecek', money(200000)], false);
        $asked([])->assertSeeInOrder(['id="return-summary"', 'İade Edilecek', money(0), 'İade etmek istediğiniz en az bir ürünü seçin.'], false);
    }

    public function test_a_return_never_promises_more_than_what_is_left_to_give_back(): void
    {
        [$order] = $this->order(['subtotal' => 125000, 'shipping_total' => 0, 'grand_total' => 125000]);
        app(OrderStatusTransitions::class)->refund($order, 125000, 'Hasarlı geldi');

        $this->actingAs($order->user)->get(route('return-request', $order))->assertOk()
            ->assertSeeInOrder(['id="return-summary"', 'İade Edilecek', money(0)], false);
    }

    public function test_the_gift_card_balance_needs_no_account(): void
    {
        [$order, $item] = $this->order(['payment_method' => PaymentMethod::BankTransfer]);

        $this->actingAs($order->user)
            ->post(route('return-request.store', $order), $this->form($order, $item, ['refund_method' => 'store_credit', 'refund_iban' => self::IBAN, 'refund_account_holder' => 'Elif Demir']))
            ->assertStatus(303);

        $this->assertNull(ReturnRequest::query()->sole()->refund_iban);
    }

    public function test_the_iban_rule_reads_the_check_digits(): void
    {
        $this->assertTrue(Iban::isValid(self::IBAN));
        $this->assertTrue(Iban::isValid('tr330006100519786457841326'));
        $this->assertFalse(Iban::isValid('TR33 0006 1005 1978 6457 8413 27'));
        $this->assertFalse(Iban::isValid('DE89 3704 0044 0532 0130 00'));
        $this->assertFalse(Iban::isValid(''));
    }
}
