<?php

namespace Tests\Feature\Pages\Promo;

use App\Enums\ReturnResolution;
use App\Mail\ReturnReceived;
use App\Models\GiftReceipt;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The gift's recipient changes or returns it from the gift receipt
 * without an account: the buyer is not told, no price is shown, the
 * e-mails and the balance go to the recipient.
 */
class GiftReturnPageTest extends PromoPageTestCase
{
    use SeedsCustomers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCustomers();
    }

    private function receipt(): GiftReceipt
    {
        return GiftReceipt::query()->where('number', 'HF-2026-000012')->firstOrFail();
    }

    private function firstItem(): OrderItem
    {
        return OrderItem::query()->findOrFail((int) $this->receipt()->items[0]['order_item_id']);
    }

    public function test_the_return_page_opens_only_after_the_signed_receipt(): void
    {
        $this->get(route('gift-return', ['mode' => 'credit']))->assertRedirect(route('home'));

        $this->get($this->receipt()->viewUrl('tr'))->assertOk();
        $response = $this->get(route('gift-return', ['mode' => 'credit']));

        $response->assertOk();
        $this->assertTitle($response, 'Hediyenizi Bakiyeye Çevirin');
        $response->assertSee('Elif’e haber verilmez; fiyat size de gösterilmez.');
        $response->assertSee('noindex', false);

        $main = Str::between((string) $response->getContent(), '<main', '</main>');
        $this->assertStringContainsString(e($this->firstItem()->name), $main);
        $this->assertStringNotContainsString('TL', strip_tags($main));
    }

    public function test_the_recipient_turns_the_gift_into_balance(): void
    {
        Mail::fake();
        $item = $this->firstItem();

        $this->get($this->receipt()->viewUrl('tr'));
        $response = $this->post(route('gift-return.store'), [
            'mode' => 'credit',
            'items' => [$item->getKey()],
            'reasons' => [$item->getKey() => 'disliked_scent'],
            'name' => 'Deniz Kaya',
            'email' => 'Deniz@Fevehan.com',
        ]);

        $response->assertRedirect(route('gift-return'));

        $return = ReturnRequest::query()->latest('id')->firstOrFail();
        $this->assertNull($return->user_id);
        $this->assertSame('deniz@fevehan.com', $return->contact_email);
        $this->assertSame('store_credit', $return->refund_to);
        $this->assertSame(ReturnResolution::Refund, $return->resolution);
        $this->assertSame('deniz@fevehan.com', $return->recipientEmail());
        $this->assertNotNull($this->receipt()->used_at);

        $done = $this->get(route('gift-return'));
        $done->assertOk();
        $done->assertSee($return->number);
        $done->assertSee((string) $return->return_code);

        Mail::assertQueued(ReturnReceived::class, fn (ReturnReceived $mail): bool => $mail->hasTo('deniz@fevehan.com') && ! $mail->hasTo($return->order->email));
    }

    public function test_an_exchange_keeps_the_variant_at_the_same_price(): void
    {
        $item = $this->firstItem();
        $other = ProductVariant::query()->where('price', $item->unit_price)->where('stock', '>', 0)->whereKeyNot($item->product_variant_id)->first();

        if ($other === null) {
            $other = ProductVariant::query()->whereKeyNot($item->product_variant_id)->firstOrFail();
            $other->forceFill(['price' => $item->unit_price, 'stock' => 5])->save();
        }

        $this->get($this->receipt()->viewUrl('tr'));
        $this->get(route('gift-return', ['mode' => 'exchange']))->assertOk()->assertSee('Hediyenizi Değiştirin');

        $this->post(route('gift-return.store'), [
            'mode' => 'exchange',
            'items' => [$item->getKey()],
            'exchange' => [$item->getKey() => $other->getKey()],
            'name' => 'Deniz Kaya',
            'email' => 'deniz@fevehan.com',
        ])->assertRedirect(route('gift-return'));

        $return = ReturnRequest::query()->with('items')->latest('id')->firstOrFail();
        $this->assertSame(ReturnResolution::Exchange, $return->resolution);
        $this->assertSame($other->getKey(), $return->items->first()->exchange_variant_id);
    }

    /** Most of the catalogue has no stock count (null: sold without counting): it is offered, a counted zero is not. */
    public function test_an_exchange_offers_uncounted_stock_and_not_a_sold_out_variant(): void
    {
        $item = $this->firstItem();
        [$uncounted, $soldOut] = ProductVariant::query()->whereHas('product', fn (Builder $product) => $product->visible())
            ->whereKeyNot($item->product_variant_id)->take(2)->get()->all();
        $uncounted->forceFill(['price' => $item->unit_price, 'stock' => null])->save();
        $soldOut->forceFill(['price' => $item->unit_price, 'stock' => 0])->save();

        $this->get($this->receipt()->viewUrl('tr'));
        $this->get(route('gift-return', ['mode' => 'exchange']))->assertOk()
            ->assertSee('<option value="'.$uncounted->getKey().'"', false)
            ->assertDontSee('<option value="'.$soldOut->getKey().'"', false);

        $form = ['mode' => 'exchange', 'items' => [$item->getKey()], 'name' => 'Deniz Kaya', 'email' => 'deniz@fevehan.com'];
        $this->post(route('gift-return.store'), $form + ['exchange' => [$item->getKey() => $soldOut->getKey()]])
            ->assertSessionHasErrors('exchange.'.$item->getKey());
        $this->post(route('gift-return.store'), $form + ['exchange' => [$item->getKey() => $uncounted->getKey()]])
            ->assertRedirect(route('gift-return'));

        $this->assertSame($uncounted->getKey(), ReturnRequest::query()->with('items')->latest('id')->firstOrFail()->items->first()->exchange_variant_id);
    }

    public function test_a_dearer_variant_is_refused(): void
    {
        $item = $this->firstItem();
        $dearer = ProductVariant::query()->whereKeyNot($item->product_variant_id)->firstOrFail();
        $dearer->forceFill(['price' => $item->unit_price + 10000, 'stock' => 5])->save();

        $this->get($this->receipt()->viewUrl('tr'));
        $this->post(route('gift-return.store'), [
            'mode' => 'exchange',
            'items' => [$item->getKey()],
            'exchange' => [$item->getKey() => $dearer->getKey()],
            'name' => 'Deniz Kaya',
            'email' => 'deniz@fevehan.com',
        ])->assertSessionHasErrors('exchange.'.$item->getKey());

        $this->assertNull($this->receipt()->used_at);
    }

    public function test_a_used_receipt_cannot_post_again(): void
    {
        $receipt = $this->receipt();
        $this->get($receipt->viewUrl('tr'));
        $receipt->forceFill(['used_at' => now()])->save();

        $this->post(route('gift-return.store'), [
            'mode' => 'credit',
            'items' => [$this->firstItem()->getKey()],
            'name' => 'Deniz Kaya',
            'email' => 'deniz@fevehan.com',
        ])->assertSessionHasErrors('items');

        $this->assertSame(0, ReturnRequest::query()->whereNotNull('gift_receipt_id')->count());
    }
}
