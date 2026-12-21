<?php

namespace Tests\Feature\Pages\Services;

use App\Domain\Cart\CartService;
use App\Enums\FormType;
use App\Events\FormSubmitted;
use App\Events\KvkkRequestSubmitted;
use App\Http\Requests\Forms\EventsRequest;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\FormSubmission;
use App\Models\KvkkRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

/**
 * The content and services forms (App\Http\Controllers\Content\FormController):
 * each is kept and announced by event (never mailed here), answers 303 with
 * its thanks, and refuses wrong input field by field.
 */
class FormControllerTest extends ServicesPageTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([FormSubmitted::class, KvkkRequestSubmitted::class]);
    }

    /** @return array<string, string> */
    private function contact(): array
    {
        return ['name' => 'Ada Yılmaz', 'email' => 'Ada.Yilmaz@gmail.com', 'phone_country' => 'TR', 'phone' => '0532 123 45 67'];
    }

    #[Test]
    public function a_wholesale_application_is_kept_with_its_details(): void
    {
        $this->post('/toptan-satis/', [
            ...$this->contact(),
            'company' => 'Ada Mum Ltd. Şti.',
            'tax_number' => '1234567890',
            'tax_office' => 'Kadıköy',
            'store_type' => 'concept',
            'website' => 'adamum.com.tr',
        ])->assertStatus(303)
            ->assertRedirect(route('wholesale').'#ws-form')
            ->assertSessionHas('status', 'Başvurunuzu aldık. Mağazanızı inceleyip 3 iş günü içinde e-postayla yanıt vereceğiz.');

        $submission = FormSubmission::query()->sole();
        $this->assertSame(FormType::Wholesale, $submission->type);
        $this->assertSame('Ada Mum Ltd. Şti.', $submission->company);
        $this->assertSame('ada.yilmaz@gmail.com', $submission->email);
        $this->assertSame('+905321234567', $submission->phone);
        $this->assertSame('tr', $submission->locale);
        $this->assertSame(['tax_number' => '1234567890', 'tax_office' => 'Kadıköy', 'store_type' => 'concept', 'website' => 'adamum.com.tr'], array_diff_key($submission->data, ['phone_country' => true]));
        Event::assertDispatched(FormSubmitted::class, fn (FormSubmitted $event): bool => $event->submission->is($submission));
    }

    #[Test]
    public function a_wholesale_application_with_wrong_fields_goes_back_to_the_form(): void
    {
        $this->from('/toptan-satis/')->post('/toptan-satis/', [
            ...$this->contact(),
            'phone' => '',
            'tax_number' => '1234567891',
            'store_type' => 'kiosk',
        ])->assertRedirect(route('wholesale').'#ws-form')
            ->assertSessionHasErrors([
                'company' => 'Firma unvanını yazın.',
                'tax_number' => 'Geçerli bir vergi numarası girin.',
                'tax_office' => 'Vergi dairesini yazın.',
                'store_type' => 'Listeden bir seçenek seçin.',
                'website' => 'Mağazanızın adresini ya da web sitesini yazın.',
                'phone' => 'Telefon numaranızı yazın.',
            ]);

        $this->assertDatabaseCount('form_submissions', 0);
        Event::assertNotDispatched(FormSubmitted::class);
    }

    #[Test]
    public function an_event_quote_is_kept_and_the_date_must_leave_eight_weeks(): void
    {
        $this->post('/dugun-ve-ozel-gunler/', [
            ...$this->contact(),
            'phone' => '',
            'event_type' => 'wedding',
            'quantity' => '120',
            'event_date' => EventsRequest::earliestDate(),
            'package' => 'match',
            'event_note' => 'Elif & Can, krem kurdele.',
        ])->assertStatus(303)
            ->assertRedirect(route('events').'#ev-form')
            ->assertSessionHas('status');

        $submission = FormSubmission::query()->sole();
        $this->assertSame(FormType::Events, $submission->type);
        $this->assertNull($submission->phone);
        $this->assertSame(120, $submission->data['quantity']);
        $this->assertSame('match', $submission->data['package']);
        $this->assertSame(EventsRequest::earliestDate(), $submission->data['event_date']);
        Event::assertDispatchedTimes(FormSubmitted::class, 1);

        $this->post('/dugun-ve-ozel-gunler/', [
            ...$this->contact(),
            'event_type' => 'wedding',
            'quantity' => '12',
            'event_date' => now()->addWeeks(8)->subDay()->format('Y-m-d'),
            'package' => 'gold',
        ])->assertSessionHasErrors([
            'quantity' => 'En az 30 adet.',
            'event_date' => 'En erken 8 hafta sonrası.',
            'package' => 'Bir paket seçin.',
        ]);

        $this->assertDatabaseCount('form_submissions', 1);
    }

    #[Test]
    public function a_space_scenting_request_is_kept_without_a_form_on_the_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/mekan-kokulandirma/', [
            ...$this->contact(),
            'company' => 'Moda Otel',
            'city' => 'İstanbul',
            'area_m2' => '320',
            'note' => 'Lobi ve koridorlar.',
        ])->assertStatus(303)
            ->assertRedirect(route('space-scenting'))
            ->assertSessionHas('status', 'Keşif görüşmesi için iki iş günü içinde sizi arayacağız.');

        $submission = FormSubmission::query()->sole();
        $this->assertSame(FormType::SpaceScenting, $submission->type);
        $this->assertSame($user->id, $submission->user_id);
        $this->assertSame('Moda Otel', $submission->company);
        $this->assertSame(320, $submission->data['area_m2']);

        $this->post('/mekan-kokulandirma/', ['name' => 'Ada'])
            ->assertSessionHasErrors(['email', 'phone', 'company']);
    }

    #[Test]
    public function early_access_is_kept_once_per_address_and_collection(): void
    {
        $this->post('/erken-erisim/', ['notify' => 'winter-2027'])
            ->assertSessionHasErrors(['email' => 'E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com']);

        $this->post('/erken-erisim/', ['notify' => 'winter-2027', 'email' => 'Ada.Yilmaz@gmail.com'])
            ->assertStatus(303)
            ->assertRedirect(route('early-access').'#ea-notify')
            ->assertSessionHas('status', 'Satış başladığında ada.yilmaz@gmail.com adresine tek bir e-posta göndereceğiz.');

        $this->post('/erken-erisim/', ['notify' => 'winter-2027', 'email' => 'ada.yilmaz@gmail.com'])
            ->assertStatus(303)
            ->assertSessionHas('status');

        $submission = FormSubmission::query()->sole();
        $this->assertSame(FormType::EarlyAccess, $submission->type);
        $this->assertSame(['notify' => 'winter-2027'], $submission->data);
        Event::assertDispatchedTimes(FormSubmitted::class, 1);

        $this->post('/erken-erisim/', ['notify' => 'winter 2027!', 'email' => 'ada.yilmaz@gmail.com'])
            ->assertSessionHasErrors(['notify' => 'Bu koleksiyon için bildirim alınamıyor.']);
    }

    #[Test]
    public function a_signed_in_member_asks_for_early_access_with_their_own_address(): void
    {
        $user = User::factory()->create(['email' => 'uye.adres@gmail.com']);

        $this->actingAs($user)->post('/erken-erisim/', ['notify' => 'winter-2027'])
            ->assertStatus(303)
            ->assertSessionHasNoErrors();

        $submission = FormSubmission::query()->sole();
        $this->assertSame('uye.adres@gmail.com', $submission->email);
        $this->assertSame($user->id, $submission->user_id);
    }

    #[Test]
    public function a_careers_application_keeps_the_cv_on_the_private_disk(): void
    {
        Storage::fake('local');

        $this->post('/kariyer/', [
            ...$this->contact(),
            'position' => 'Atölye Ustası',
            'message' => 'Dökümde beş yıl deneyimim var.',
            'cv' => UploadedFile::fake()->create('ozgecmis.pdf', 300, 'application/pdf'),
        ])->assertStatus(303)
            ->assertRedirect(route('careers'))
            ->assertSessionHas('status');

        $submission = FormSubmission::query()->sole();
        $this->assertSame(FormType::Careers, $submission->type);
        $this->assertCount(1, $submission->attachments);
        $this->assertStringStartsWith('form-submissions/careers/', $submission->attachments[0]);
        Storage::disk('local')->assertExists($submission->attachments[0]);
        Event::assertDispatched(FormSubmitted::class);

        $this->post('/kariyer/', [
            ...$this->contact(),
            'cv' => UploadedFile::fake()->create('ozgecmis.png', 300, 'image/png'),
        ])->assertSessionHasErrors(['cv' => 'Özgeçmişinizi PDF ya da Word dosyası olarak ekleyin.']);

        $this->post('/kariyer/', [
            ...$this->contact(),
            'cv' => UploadedFile::fake()->create('ozgecmis.pdf', 6000, 'application/pdf'),
        ])->assertSessionHasErrors(['cv' => 'Özgeçmiş en çok 5 MB olabilir.']);

        $this->assertDatabaseCount('form_submissions', 1);
    }

    #[Test]
    public function a_kvkk_application_gets_its_number_and_is_announced(): void
    {
        Storage::fake('local');

        $this->post('/kvkk-basvuru-formu/', [
            ...$this->contact(),
            'national_id' => '10000000146',
            'address' => 'Caferağa Mah. Moda Cad. No.: 40, Kadıköy, İstanbul',
            'relation' => 'customer',
            'requests' => ['learn', 'delete'],
            'details' => 'Hesabımdaki adres bilgilerinin silinmesini istiyorum.',
            'attachments' => [UploadedFile::fake()->create('kimlik.pdf', 200, 'application/pdf')],
            'reply_by' => 'email',
            'declaration' => '1',
        ])->assertStatus(303)
            ->assertRedirect(route('kvkk-request'));

        $application = KvkkRequest::query()->sole();
        $this->assertMatchesRegularExpression('/^KVKK-\d{4}-\d+$/', (string) $application->number);
        $this->assertSame('10000000146', $application->national_id);
        $this->assertSame(['learn', 'delete'], $application->requests);
        $this->assertTrue($application->declaration);
        $this->assertCount(1, $application->attachments);
        Storage::disk('local')->assertExists($application->attachments[0]);
        $this->assertSame(
            'Başvurunuzu aldık. Başvuru numaranız '.$application->number.'; en geç 30 gün içinde ücretsiz yanıt vereceğiz.',
            session('status'),
        );
        Event::assertDispatched(KvkkRequestSubmitted::class, fn (KvkkRequestSubmitted $event): bool => $event->kvkkRequest->is($application));
    }

    #[Test]
    public function a_kvkk_application_needs_identity_requests_and_the_declaration(): void
    {
        $this->post('/kvkk-basvuru-formu/', [
            ...$this->contact(),
            'national_id' => '12345678901',
            'relation' => 'neighbour',
            'reply_by' => 'email',
        ])->assertSessionHasErrors([
            'national_id' => 'Geçerli bir T.C. kimlik numarası girin.',
            'address' => 'Tebligat adresinizi yazın.',
            'relation' => 'Listeden bir seçenek seçin.',
            'requests' => 'En az bir talep seçin.',
            'declaration' => 'Başvuruyu göndermek için beyanı onaylayın.',
        ]);

        $this->assertDatabaseCount('kvkk_requests', 0);
        Event::assertNotDispatched(KvkkRequestSubmitted::class);
    }

    #[Test]
    public function a_foreign_applicant_writes_a_passport_number(): void
    {
        $this->post('/kvkk-basvuru-formu/', [
            ...$this->contact(),
            'national_id' => 'u 1234567',
            'address' => 'Caferağa Mah. Moda Cad. No.: 40, Kadıköy, İstanbul',
            'relation' => 'visitor',
            'requests' => ['info'],
            'details' => 'Verilerim işleniyor mu?',
            'reply_by' => 'post',
            'declaration' => '1',
        ])->assertStatus(303)->assertSessionHasNoErrors();

        $this->assertSame('U1234567', KvkkRequest::query()->sole()->national_id);
    }

    #[Test]
    public function a_set_goes_into_the_cart_in_one_box_with_its_note(): void
    {
        $this->post('/kendi-setinizi-olusturun/', [
            'items' => ['amber-ve-sedir', 'kuru-gul', 'beyaz-ada-cayi'],
            'box_type' => 'wooden',
            'gift_message' => 'İyi ki doğdun!',
        ])->assertStatus(303)
            ->assertRedirect(route('cart'))
            ->assertSessionHas('status', 'Ürünler sepetinize eklendi.');

        $lines = CartItem::query()->get();
        $this->assertCount(3, $lines);
        $this->assertCount(1, $lines->pluck('options.box.id')->unique());
        $this->assertSame(['wooden'], $lines->pluck('options.box.type')->unique()->values()->all());

        $cart = Cart::query()->sole();
        $this->assertTrue($cart->gift_wrap);
        $this->assertSame('İyi ki doğdun!', $cart->gift_message);
    }

    #[Test]
    public function a_whole_set_is_fifteen_percent_off_until_a_product_leaves(): void
    {
        $this->post('/kendi-setinizi-olusturun/', [
            'items' => ['amber-ve-sedir', 'kuru-gul', 'beyaz-ada-cayi'],
            'box_type' => 'wooden',
        ])->assertStatus(303);

        $cart = app(CartService::class);
        $lines = $cart->lines();

        foreach ($lines as $line) {
            $price = (int) $line->variant->price;
            $this->assertTrue($line->inSet);
            $this->assertSame($price - (int) round($price * 0.15), $line->unitPrice);
            $this->assertGreaterThanOrEqual($price, (int) $line->compareAtPrice);
            $this->assertFalse($line->isDiscountable());
            $this->assertSame(1, $line->maxQuantity());
        }

        $this->assertSame((int) config('shop.gift_wrap.box_price'), $cart->totals()->giftWrap);

        $cart->update($lines->first()->id, 4);
        $cart->forget();
        $this->assertSame(1, $cart->lines()->first()->quantity);

        $cart->remove($lines->first()->id);
        $cart->forget();

        foreach ($cart->lines() as $line) {
            $this->assertFalse($line->inSet);
            $this->assertSame((int) $line->variant->price, $line->unitPrice);
        }
    }

    #[Test]
    public function the_cart_form_gives_a_box_only_to_a_whole_set(): void
    {
        $this->post(route('cart.add'), ['products' => ['amber-ve-sedir', 'siyah-tutun', 'yesil-cay', 'paculi'], 'box_type' => 'wooden']);

        $this->assertSame(0, CartItem::query()->get()->filter(fn (CartItem $item): bool => isset($item->options['box']))->count());
    }

    #[Test]
    public function a_set_with_the_wrong_count_goes_back_to_the_builder(): void
    {
        $this->from('/kendi-setinizi-olusturun/')->post('/kendi-setinizi-olusturun/', [
            'items' => ['amber-ve-sedir', 'amber-ve-sedir', 'bilinmeyen-urun'],
            'box_type' => 'kraft',
        ])->assertRedirect(route('box-builder').'#box-form')
            ->assertSessionHasErrors(['items' => 'Setiniz için 3 ürün seçin.'])
            ->assertSessionHasInput('items');

        $this->post('/kendi-setinizi-olusturun/', ['items' => ['amber-ve-sedir', 'kuru-gul', 'paculi'], 'box_type' => 'tin'])
            ->assertSessionHasErrors(['box_type' => 'Bir kutu seçin.']);

        $this->assertDatabaseCount('cart_items', 0);
    }

    #[Test]
    public function a_set_added_in_the_background_answers_for_the_drawer(): void
    {
        $this->postJson('/kendi-setinizi-olusturun/', [
            'items' => ['siyah-tutun', 'yesil-incir', 'yesil-cay'],
            'box_type' => 'kraft',
        ])->assertOk()
            ->assertExactJson(['message' => 'Ürünler sepetinize eklendi.', 'count' => 3]);

        $this->postJson('/kendi-setinizi-olusturun/', ['items' => ['siyah-tutun'], 'box_type' => 'kraft'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'Setiniz için 3 ürün seçin.']);
    }

    #[Test]
    public function the_care_guide_keeps_the_vote(): void
    {
        $this->from('/bakim-rehberi/')->post('/bakim-rehberi/', ['helpful' => 'yes'])
            ->assertStatus(303)
            ->assertRedirect('/bakim-rehberi/')
            ->assertSessionHas('helpful', true);

        $this->postJson('/bakim-rehberi/', ['helpful' => 'maybe'])->assertJsonValidationErrors('helpful');

        $this->assertDatabaseHas('helpful_votes', ['page' => 'care-hub', 'locale' => 'tr', 'is_helpful' => true]);
    }
}
