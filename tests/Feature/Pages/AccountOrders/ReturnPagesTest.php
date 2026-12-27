<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Enums\FormType;
use App\Enums\ReturnStatus;
use App\Events\FormSubmitted;
use App\Events\ReturnRequested;
use App\Models\ReturnRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

class ReturnPagesTest extends AccountOrdersTestCase
{
    #[Test]
    public function the_return_form_lists_the_lines_with_what_cannot_be_returned(): void
    {
        $order = $this->order('ORD-2026-000287');
        $response = $this->actingAs($this->elif)->get(route('return-request', $order))->assertOk();

        $this->assertTitle($response, 'İade Talebi');
        $response
            ->assertSee('<span>ORD-2026-000287</span><span>Teslim 4 Aralık 2026</span>', false)
            ->assertSee('İade İçin Son Gün 18 Aralık')
            ->assertSee('id="return-form"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('Ambalajı açılmış oda spreyleri hijyen nedeniyle iade alınamaz.')
            ->assertSee('IAD-2026-000045')
            ->assertSee('name="return_method" value="drop_off" checked', false)
            ->assertSee('name="refund_method" value="original" checked', false)
            ->assertSee('Kartıma İade')
            ->assertSee('Sonra Ne Olur?')
            ->assertSee('form="return-form"', false);

        $this->actingAs($this->elif)->get(route('en.return-request', $order))->assertOk()
            ->assertSee(__('Sonra Ne Olur?', [], 'en'));
    }

    #[Test]
    public function a_return_is_opened_with_its_code_and_announced(): void
    {
        Event::fake([ReturnRequested::class]);
        Storage::fake('local');
        $order = $this->order('ORD-2026-000287');
        $sticks = $order->items->first(fn ($item): bool => $item->product->slug === 'beyaz-ada-cayi');

        $response = $this->actingAs($this->elif)->post(route('return-request.store', $order), [
            'order' => $order->number,
            'items' => [$sticks->getKey()],
            'reasons' => [$sticks->getKey() => 'disliked_scent'],
            'return_method' => 'drop_off',
            'refund_method' => 'original',
            'photos' => [UploadedFile::fake()->image('kutu.jpg', 800, 600)],
        ]);

        $return = ReturnRequest::query()->latest('id')->firstOrFail();
        $response->assertStatus(303)->assertRedirect(route('return-detail', $return));

        $this->assertSame(ReturnStatus::Requested, $return->status);
        $this->assertMatchesRegularExpression('/^IAD-2026-\d{6}$/', $return->number);
        $this->assertMatchesRegularExpression('/^YK-\d{2} \d{3} \d{3}$/', $return->return_code);
        $this->assertSame('2026-12-24', $return->return_code_expires_at->toDateString());
        $this->assertSame((int) $sticks->unit_price, $return->refund_amount);
        $this->assertDatabaseHas('return_items', ['return_id' => $return->getKey(), 'order_item_id' => $sticks->getKey(), 'quantity' => 1, 'reason' => 'disliked_scent']);
        $this->assertNotEmpty(Storage::disk('local')->allFiles());
        Event::assertDispatched(ReturnRequested::class, fn (ReturnRequested $event): bool => $event->returnRequest->is($return));

        $this->actingAs($this->elif)->get(route('return-detail', $return))->assertOk()
            ->assertSee('İade Kodu')
            ->assertSee($return->return_code)
            ->assertSee('class="qr"', false)
            ->assertSee('Neden: Kokuyu beğenmedim');
    }

    #[Test]
    public function a_room_spray_without_its_statement_or_a_line_already_returned_cannot_be_sent(): void
    {
        Event::fake([ReturnRequested::class]);
        $order = $this->order('ORD-2026-000287');
        $spray = $order->items->first(fn ($item): bool => $item->product->slug === 'yesil-incir');
        $rose = $order->items->first(fn ($item): bool => $item->product->slug === 'kuru-gul');

        /* The spray comes back only with the statement that it is unopened; the rose is in a return already. */
        foreach ([[$spray, 'unopened.'.$spray->getKey()], [$rose, 'items']] as [$line, $error]) {
            $this->actingAs($this->elif)
                ->from(route('return-request', $order))
                ->post(route('return-request.store', $order), [
                    'items' => [$line->getKey()],
                    'return_method' => 'drop_off',
                    'refund_method' => 'original',
                ])
                ->assertRedirect(route('return-request', $order))
                ->assertSessionHasErrors($error);
        }

        Event::assertNothingDispatched();
    }

    #[Test]
    public function a_return_after_the_window_is_refused(): void
    {
        Event::fake([ReturnRequested::class]);
        $this->travelTo('2026-12-19 09:00:00');
        $order = $this->order('ORD-2026-000287');
        $sticks = $order->items->first(fn ($item): bool => $item->product->slug === 'beyaz-ada-cayi');

        $this->actingAs($this->elif)->get(route('return-request', $order))->assertOk()
            ->assertSee('Bu Sipariş İçin İade Başlatılamıyor')
            ->assertDontSee('id="return-form"', false);

        $this->actingAs($this->elif)
            ->from(route('return-request', $order))
            ->post(route('return-request.store', $order), [
                'items' => [$sticks->getKey()],
                'return_method' => 'drop_off',
                'refund_method' => 'original',
            ])
            ->assertSessionHasErrors('items');

        Event::assertNothingDispatched();
        $this->assertSame(2, ReturnRequest::query()->count());
    }

    #[Test]
    public function the_returns_page_lists_the_requests_and_the_open_orders(): void
    {
        $response = $this->actingAs($this->elif)->get(route('returns'))->assertOk();

        $this->assertTitle($response, 'İadelerim');
        $response
            ->assertSee('İade Edilebilir Siparişler')
            ->assertSee('1 Gün Kaldı')
            ->assertSee('Son gün 18 Aralık')
            ->assertSee('IAD-2026-000045')
            ->assertSee('IAD-2026-000031')
            ->assertSee('Visa •••• 4242’ye 28 Kasım’da iade edildi', false)
            ->assertSee('Boş Kaplarınızı Gönderin')
            ->assertSee(route('returns.empty-jars'), false);

        $this->actingAs($this->elif)->get(route('en.returns'))->assertOk()
            ->assertSee(__('İade Edilebilir Siparişler', [], 'en'));
    }

    #[Test]
    public function a_return_shows_its_steps_its_code_and_its_refund(): void
    {
        $return = ReturnRequest::query()->where('number', 'IAD-2026-000045')->firstOrFail();
        $response = $this->actingAs($this->elif)->get(route('return-detail', $return))->assertOk();

        $this->assertTitle($response, 'IAD-2026-000045');
        $response
            ->assertSee('<span>Sipariş ORD-2026-000287</span><span>Talep 10 Aralık 2026</span>', false)
            ->assertSee('id="os-title">Kontrol Ediliyor</h2>', false)
            ->assertSee('Bize Ulaştı')
            ->assertSee('YK-48 213 907')
            ->assertSee('Para İadesi')
            ->assertSee('Visa •••• 4242’ye.', false);

        $this->actingAs($this->stranger())->get(route('return-detail', $return))->assertNotFound();
    }

    #[Test]
    public function empty_jars_are_sent_once(): void
    {
        Event::fake([FormSubmitted::class]);

        $this->actingAs($this->elif)->post(route('returns.empty-jars'), ['empty_jars' => 1])
            ->assertStatus(303)
            ->assertRedirect(route('returns'));
        $this->actingAs($this->elif)->post(route('returns.empty-jars'), ['empty_jars' => 1])->assertStatus(303);

        $this->assertDatabaseCount('form_submissions', 1);
        $this->assertDatabaseHas('form_submissions', ['type' => FormType::EmptyJars->value, 'user_id' => $this->elif->getKey()]);
        Event::assertDispatchedTimes(FormSubmitted::class, 1);
    }
}
