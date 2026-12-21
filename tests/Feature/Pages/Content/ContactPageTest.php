<?php

namespace Tests\Feature\Pages\Content;

use App\Events\ContactSubmitted;
use App\Models\ContactRequest;
use App\Models\Product;
use App\Models\ProductQuestion;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;

class ContactPageTest extends ContentPageTestCase
{
    /** @return array<string, string> */
    private function valid(array $overrides = []): array
    {
        return [
            'topic' => 'order',
            'name' => 'Elif Demir',
            'email' => 'elif@gmail.com',
            'order_number' => 'ord-2026-000318',
            'message' => 'Siparişim ne zaman gelir?',
            ...$overrides,
        ];
    }

    #[Test]
    public function the_contact_page_shows_the_tiles_the_form_and_the_channels(): void
    {
        $response = $this->get('/iletisim/')->assertOk()->assertSee('support__trigger', false);

        $this->assertTitle($response, 'İletişim');
        $response
            ->assertSee('"@type": "ContactPage"', false)
            ->assertSee('Yazmadan Önce')
            ->assertSee(route('order-tracking'), false)
            ->assertSee('action="'.route('contact.store').'"', false)
            ->assertSee('<option value="corporate">Kurumsal Hediye ve Mekân Kokulandırma</option>', false)
            ->assertSee(route('corporate-gifts').'#teklif', false);
    }

    #[Test]
    public function a_product_question_waits_under_its_product(): void
    {
        Event::fake([ContactSubmitted::class]);
        $product = Product::query()->visible()->firstOrFail();
        $slug = $product->getTranslations('slug')['tr'];

        $this->get('/iletisim/?topic=product&product='.$slug)
            ->assertOk()
            ->assertSee('<input type="hidden" name="product" value="'.$slug.'">', false);

        $this->post(route('contact.store'), $this->valid(['topic' => 'product', 'order_number' => '', 'product' => $slug, 'message' => 'Fitili pamuk mu?']))
            ->assertStatus(303);

        $question = ProductQuestion::query()->where('product_id', $product->getKey())->latest('id')->firstOrFail();
        $this->assertSame('Fitili pamuk mu?', $question->question);
        $this->assertSame('elif@gmail.com', $question->email);
        $this->assertTrue(ContactRequest::query()->where('topic', 'product')->exists());
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $this->get('/en/contact/')->assertOk()->assertSee('<html lang="en"', false);
    }

    #[Test]
    public function a_link_chooses_the_topic_and_the_order(): void
    {
        $this->get('/iletisim/?topic=return&order_number=ord-2026-000318')
            ->assertOk()
            ->assertSee('<option value="return" selected>', false)
            ->assertSee('value="ORD-2026-000318"', false);
    }

    #[Test]
    public function a_message_is_numbered_and_announced(): void
    {
        Event::fake([ContactSubmitted::class]);

        $this->post('/iletisim/', $this->valid())
            ->assertStatus(303)
            ->assertRedirect(route('contact').'#ct-form')
            ->assertSessionHas('status')
            ->assertSessionHas('contact_number');

        $contact = ContactRequest::query()->sole();
        $this->assertStringStartsWith('TLP-', $contact->number);
        $this->assertSame('ORD-2026-000318', $contact->order_number);
        $this->assertSame('order', $contact->topic);
        Event::assertDispatched(ContactSubmitted::class, fn (ContactSubmitted $event): bool => $event->contactRequest->is($contact));
    }

    #[Test]
    public function the_thanks_shows_the_request_number(): void
    {
        $this->withSession(['status' => 'Mesajınızı aldık.', 'contact_number' => 'TLP-2026-000001'])
            ->get('/iletisim/')
            ->assertOk()
            ->assertSee('Mesajınız Alındı · TLP-2026-000001')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    #[Test]
    public function an_incomplete_message_stays_on_the_form(): void
    {
        Event::fake([ContactSubmitted::class]);

        $this->from('/iletisim/')
            ->post('/iletisim/', $this->valid(['topic' => 'wholesale', 'email' => 'yok', 'order_number' => '318', 'message' => '']))
            ->assertRedirect(route('contact').'#ct-form')
            ->assertSessionHasErrors(['topic', 'email', 'order_number', 'message']);

        $this->assertSame(0, ContactRequest::query()->count());
        Event::assertNotDispatched(ContactSubmitted::class);
    }

    #[Test]
    public function the_page_with_errors_is_titled_as_an_error(): void
    {
        $this->keepSession($this->from('/iletisim/')->post('/iletisim/', $this->valid(['email' => 'yok'])));

        $response = $this->get('/iletisim/')
            ->assertOk()
            ->assertSee('Geçerli bir e-posta adresi yazın.')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertTitle($response, 'Hata: İletişim');
    }
}
