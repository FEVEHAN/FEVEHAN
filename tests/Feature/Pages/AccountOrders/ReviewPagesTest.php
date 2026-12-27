<?php

namespace Tests\Feature\Pages\AccountOrders;

use App\Domain\Reviews\ReviewInbox;
use App\Enums\ReviewStatus;
use App\Events\ReviewSubmitted;
use App\Http\Controllers\Public\ReviewWriteController;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;

class ReviewPagesTest extends AccountOrdersTestCase
{
    #[Test]
    public function the_reviews_page_lists_what_waits_and_what_was_written(): void
    {
        $response = $this->actingAs($this->elif)->get(route('account-reviews'))->assertOk();

        $this->assertTitle($response, 'Değerlendirmelerim');
        $response->assertSee('Yeşil İncir')->assertSee('Beyaz Ada Çayı');

        $this->actingAs($this->elif)->get(route('en.account-reviews'))->assertOk()
            ->assertSee(__('Değerlendirmelerim', [], 'en'));
    }

    #[Test]
    public function a_customer_who_has_not_bought_the_product_is_told_why(): void
    {
        $notice = 'Bu Ürünü Henüz Almadınız';
        $bought = $this->order('ORD-2026-000287')->items->first()->product;
        $other = Product::factory()->create(['status' => 'active', 'published_at' => now()->subDay()]);

        $this->actingAs($this->elif);
        $this->get(route('account-reviews', ['product' => $other->slug]))->assertOk()->assertSee($notice)->assertSee($other->url, false);
        $this->get(route('account-reviews', ['product' => $bought->slug]))->assertOk()->assertDontSee($notice);
        $this->get(route('account-reviews'))->assertOk()->assertDontSee($notice);
    }

    #[Test]
    public function the_owner_writes_a_review_with_a_photo(): void
    {
        Event::fake([ReviewSubmitted::class]);
        Storage::fake('public');
        $order = $this->order('ORD-2026-000287');

        $this->actingAs($this->elif)->get(route('review-write', $order))->assertOk()
            ->assertSee('Yeşil İncir')
            ->assertSee('<form class="stack stack--lg" action="'.route('review-write.store', $order).'" method="post" enctype="multipart/form-data"', false);

        $this->actingAs($this->elif)->post(route('review-write.store', $order), [
            'reviews' => ['yesil-incir' => [
                'rating' => 5,
                'body' => 'Salonda hafif ve ferah kokuyor.',
                'photos' => [UploadedFile::fake()->image('salon.jpg', 1200, 900)],
            ]],
            'delivery_rating' => 5,
            'packaging_rating' => 4,
        ])->assertStatus(303)->assertRedirect(route('account-reviews'))->assertSessionHas('status');

        $review = Review::query()->where('order_id', $order->getKey())->latest('id')->firstOrFail();
        $this->assertSame(5, (int) $review->rating);
        $this->assertSame(ReviewStatus::Pending, $review->status);
        $this->assertCount(1, (array) $review->photos);
        Storage::disk('public')->assertExists($review->photos[0]);
        Event::assertDispatched(ReviewSubmitted::class, fn (ReviewSubmitted $event): bool => $event->review->is($review));
    }

    #[Test]
    public function a_product_that_is_not_in_the_order_is_refused_and_nothing_is_saved(): void
    {
        Event::fake([ReviewSubmitted::class]);
        $order = $this->order('ORD-2026-000287');
        $before = Review::query()->count();

        $this->actingAs($this->elif)
            ->from(route('review-write', $order))
            ->post(route('review-write.store', $order), ['reviews' => ['boyle-bir-urun-yok' => ['rating' => 5]]])
            ->assertRedirect(route('review-write', $order))
            ->assertSessionHasErrors('reviews.boyle-bir-urun-yok')
            ->assertSessionMissing('status');

        /* A product on sale that this order does not have, sent beside one it has: neither is saved. */
        $this->actingAs($this->elif)
            ->from(route('review-write', $order))
            ->post(route('review-write.store', $order), ['reviews' => [
                'yesil-incir' => ['rating' => 5, 'body' => 'Salonda hafif ve ferah kokuyor.'],
                'sicak-amber' => ['rating' => 1],
            ]])
            ->assertSessionHasErrors('reviews.sicak-amber')
            ->assertSessionDoesntHaveErrors('reviews.yesil-incir');

        $this->assertSame($before, Review::query()->count());
        $this->assertDatabaseMissing('reviews', ['order_id' => $order->getKey(), 'body' => 'Salonda hafif ve ferah kokuyor.']);
        Event::assertNothingDispatched();

        $this->actingAs($this->elif)->get(route('review-write', $order))->assertOk();
    }

    #[Test]
    public function a_photo_that_is_not_an_image_is_refused(): void
    {
        Event::fake([ReviewSubmitted::class]);
        $order = $this->order('ORD-2026-000287');

        $this->actingAs($this->elif)
            ->from(route('review-write', $order))
            ->post(route('review-write.store', $order), [
                'reviews' => ['yesil-incir' => [
                    'rating' => 4,
                    'photos' => [UploadedFile::fake()->create('belge.pdf', 100, 'application/pdf')],
                ]],
            ])
            ->assertSessionHasErrors('reviews.yesil-incir.photos.0');

        $this->actingAs($this->elif)
            ->from(route('review-write', $order))
            ->post(route('review-write.store', $order), [
                'reviews' => ['yesil-incir' => [
                    'rating' => 4,
                    'photos' => array_fill(0, 4, UploadedFile::fake()->image('a.jpg')),
                ]],
            ])
            ->assertSessionHasErrors('reviews.yesil-incir.photos');

        Event::assertNothingDispatched();
    }

    #[Test]
    public function a_review_video_loses_its_place_and_dates_and_plays_on_the_product_page(): void
    {
        Event::fake([ReviewSubmitted::class]);
        Storage::fake('public');
        $order = $this->order('ORD-2026-000287');
        $box = fn (string $type, string $body): string => pack('N', 8 + strlen($body)).$type.$body;
        $film = $box('ftyp', 'isom0000')
            .$box('moov', $box('mvhd', "\0\0\0\0".pack('N2', 3900000000, 3900000000).'timescale').$box('udta', '+40.9876+029.0254/iPhone'))
            .$box('mdat', 'picture and sound');

        $this->actingAs($this->elif)->post(route('review-write.store', $order), [
            'reviews' => ['yesil-incir' => ['rating' => 5, 'video' => UploadedFile::fake()->createWithContent('salon.mp4', $film)]],
        ])->assertStatus(303)->assertSessionHasNoErrors();

        $review = Review::query()->where('order_id', $order->getKey())->latest('id')->firstOrFail();
        $stored = (string) Storage::disk('public')->get((string) $review->video);
        $this->assertSame(strlen($film), strlen($stored));
        $this->assertStringNotContainsString('+40.9876', $stored);
        $this->assertStringNotContainsString(pack('N', 3900000000), $stored);
        $this->assertStringContainsString('picture and sound', $stored);

        $review->forceFill(['status' => ReviewStatus::Published, 'published_at' => now()])->save();
        $this->get($review->product->url)->assertOk()
            ->assertSee('videosu, oynat"', false)
            ->assertSee('<video class="lightbox__video" controls preload="none" playsinline src="'.Storage::disk('public')->url($review->video).'"', false);
    }

    #[Test]
    public function a_file_that_is_not_a_video_is_refused(): void
    {
        Event::fake([ReviewSubmitted::class]);
        Storage::fake('public');
        $order = $this->order('ORD-2026-000287');

        foreach ([UploadedFile::fake()->create('belge.pdf', 10, 'application/pdf'), UploadedFile::fake()->createWithContent('salon.mp4', 'not a video at all')] as $file) {
            $this->actingAs($this->elif)->from(route('review-write', $order))
                ->post(route('review-write.store', $order), ['reviews' => ['yesil-incir' => ['rating' => 4, 'video' => $file]]])
                ->assertSessionHasErrors();
        }

        Event::assertNothingDispatched();
    }

    #[Test]
    public function a_signed_link_opens_the_form_without_signing_in(): void
    {
        Event::fake([ReviewSubmitted::class]);
        $order = $this->order('ORD-2026-000287');
        $url = URL::signedRoute('review-write', ['order' => $order]);

        $this->get($url.'&rating=4&product=yesil-incir')->assertOk()->assertSee('Yeşil İncir');

        $this->get(route('review-write', $order))->assertRedirect(route('login'));
        $this->actingAs($this->stranger())->get(route('review-write', $order))->assertNotFound();
    }

    #[Test]
    public function a_guest_sends_the_signed_form(): void
    {
        Event::fake([ReviewSubmitted::class]);
        $order = $this->order('ORD-2026-000287');

        $this->post(URL::signedRoute('review-write.store', ['order' => $order]), [
            'reviews' => ['beyaz-ada-cayi' => ['rating' => 4]],
        ])->assertStatus(303)->assertSessionHas('status');

        Event::assertDispatchedTimes(ReviewSubmitted::class, 1);

        $this->post(route('review-write.store', $order), [
            'reviews' => ['beyaz-ada-cayi' => ['rating' => 4]],
        ])->assertRedirect(route('login'));
    }

    #[Test]
    public function the_owner_cannot_write_a_first_review_after_the_review_days(): void
    {
        Event::fake([ReviewSubmitted::class]);
        $order = $this->order('ORD-2026-000287');
        $closed = 'Değerlendirme Süresi Doldu';
        $before = Review::query()->count();

        $this->travelTo($order->delivered_at->copy()->addDays(ReviewInbox::windowDays())->endOfDay());
        $this->actingAs($this->elif)->get(route('review-write', $order))->assertOk()
            ->assertDontSee($closed)
            ->assertSee('name="reviews[yesil-incir][rating]"', false);

        $this->travelTo($order->delivered_at->copy()->addDays(ReviewInbox::windowDays() + 1)->startOfDay());
        $this->actingAs($this->elif)->get(route('review-write', $order))->assertOk()
            ->assertSee($closed)
            ->assertSee(ReviewWriteController::closedMessage())
            ->assertDontSee('name="reviews[yesil-incir][rating]"', false);
        $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk()
            ->assertDontSee('Kokular Evinize Nasıl Yerleşti?');

        $this->actingAs($this->elif)
            ->from(route('review-write', $order))
            ->post(route('review-write.store', $order), ['reviews' => ['yesil-incir' => ['rating' => 5]]])
            ->assertRedirect(route('review-write', $order))
            ->assertSessionHasErrors(['reviews.yesil-incir' => ReviewWriteController::closedMessage()])
            ->assertSessionMissing('status');

        $this->assertSame($before, Review::query()->count());
        Event::assertNotDispatched(ReviewSubmitted::class);
    }

    #[Test]
    public function the_signed_link_and_a_written_review_outlive_the_review_days(): void
    {
        Event::fake([ReviewSubmitted::class]);
        $order = $this->order('ORD-2026-000287');
        $written = $order->items->map->product->firstOrFail(fn (Product $product): bool => $product->slug === 'yesil-incir');
        Review::factory()->create([
            'order_id' => $order->getKey(),
            'user_id' => $this->elif->getKey(),
            'product_id' => $written->getKey(),
            'status' => ReviewStatus::Rejected,
            'body' => 'İlk yazdığım metin.',
        ]);

        $this->travelTo($order->delivered_at->copy()->addDays(ReviewInbox::windowDays() + 1)->startOfDay());

        $this->actingAs($this->elif)->get(route('review-write', $order))->assertOk()
            ->assertSee('Değerlendirme Süresi Doldu')
            ->assertSee('İlk yazdığım metin.')
            ->assertSee('name="reviews[yesil-incir][rating]"', false)
            ->assertDontSee('name="reviews[beyaz-ada-cayi][rating]"', false);

        $this->actingAs($this->elif)->post(route('review-write.store', $order), [
            'reviews' => ['yesil-incir' => ['rating' => 4, 'body' => 'Düzelttiğim metin.']],
        ])->assertStatus(303)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reviews', ['order_id' => $order->getKey(), 'product_id' => $written->getKey(), 'body' => 'Düzelttiğim metin.']);

        auth()->logout();
        $this->get(URL::signedRoute('review-write', ['order' => $order]))->assertOk()
            ->assertDontSee('Değerlendirme Süresi Doldu')
            ->assertSee('name="reviews[beyaz-ada-cayi][rating]"', false);
    }

    #[Test]
    public function an_order_not_delivered_has_no_review_form(): void
    {
        $this->actingAs($this->elif)->get(route('review-write', $this->order('ORD-2026-000318')))->assertNotFound();
    }
}
