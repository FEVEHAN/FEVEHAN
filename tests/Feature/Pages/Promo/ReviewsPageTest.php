<?php

namespace Tests\Feature\Pages\Promo;

use App\Enums\ReviewStatus;
use App\Models\Coupon;
use App\Models\Review;

/**
 * All customer reviews (pages_promo.py › reviews): the shop's score, the
 * customer photos, every published review led by its product, the chips,
 * the distribution filter, the order and “Faydalı mı?”.
 */
class ReviewsPageTest extends PromoPageTestCase
{
    public function test_the_reviews_page_shows_the_score_and_the_reviews_in_turkish(): void
    {
        $response = $this->get(route('reviews'));

        $response->assertOk();
        $this->assertTitle($response, 'Müşteri Yorumları')
            ->assertSee('<meta name="description" content="Satın alan müşterilerimizin düzenlenmemiş değerlendirmeleri: 4,5 ortalama, 15 değerlendirme.">', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/yorumlar/').'">', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('"@type": "AggregateRating"', false)
            ->assertSee('"ratingValue": 4.5', false)
            ->assertSee('"reviewCount": 15', false)
            ->assertSee('<span class="review-summary__value">4,5</span>', false)
            ->assertSee('data-rating="4.5"', false)
            ->assertSee('href="'.route('reviews', ['rating' => 5]).'#rv-list"', false)
            ->assertSee('Müşterilerin %93’ü 4 ya da 5 yıldız verdi.')
            ->assertSee('Müşteri Fotoğrafları')
            ->assertSee('<ul class="ugc ugc--masonry" role="list">', false)
            ->assertSee('<p class="toolbar__count">15 değerlendirmeden 10 tanesi</p>', false)
            ->assertSee('<li class="review" id="rv-1">', false)
            ->assertSee('Tam kış kokusu')
            ->assertSee('id="rv-text-12"', false)
            ->assertSee('Mağaza yanıtı')
            ->assertSee('name="helpful" value="rv-1"', false)
            ->assertSee('15 değerlendirmeden 10 tanesini görüntülüyorsunuz.')
            ->assertSee('?page=2#rv-list', false)
            ->assertSee('Yorumlara Neden Güvenebilirsiniz?')
            ->assertDontSee('<meta name="robots"', false);
    }

    public function test_a_rewarded_review_says_what_it_was_written_for(): void
    {
        $points = '<span class="review__verified"><svg class="icon icon--xs" aria-hidden="true"><use href="'.asset('assets/icons.svg').'#gift"></use></svg>Puan karşılığı yazıldı</span>';
        $coupon = Coupon::factory()->create();
        $reviews = Review::query()->published()->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();
        Review::query()->update(['rewarded_points' => 0, 'reward_coupon_id' => null]);

        $this->get(route('reviews'))->assertOk()
            ->assertDontSee('karşılığı yazıldı');

        $reviews[0]->forceFill(['rewarded_points' => 25])->save();
        $reviews[1]->forceFill(['reward_coupon_id' => $coupon->getKey()])->save();
        $reviews[2]->forceFill(['rewarded_points' => 50, 'reward_coupon_id' => $coupon->getKey()])->save();

        $this->get(route('reviews'))->assertOk()
            ->assertSee($points, false)
            ->assertSee('Kupon karşılığı yazıldı</span>', false)
            ->assertSee('Puan ve kupon karşılığı yazıldı</span>', false);
    }

    public function test_each_review_names_its_product_and_size(): void
    {
        $this->get(route('reviews'))
            ->assertOk()
            ->assertSeeInOrder(['Zeynep K.', '· Kokulu Mum, 220 g'], false)
            ->assertSee('<span class="review__verified">', false);
    }

    public function test_the_reviews_page_speaks_english(): void
    {
        $response = $this->get('/en/reviews/');

        $response->assertOk();
        $this->assertTitle($response, 'Customer Reviews')
            ->assertSee('<html lang="en"', false)
            ->assertSee('Unedited reviews from customers who bought from us: 4.5 average, 15 reviews.')
            ->assertSee('93% of customers gave 4 or 5 stars.')
            ->assertSee('Rating Summary')
            ->assertSee('With Photos')
            ->assertSee('All Reviews')
            ->assertSee('You are viewing 10 of 15 reviews.');
    }

    public function test_a_chip_narrows_the_reviews_to_one_product_type(): void
    {
        $response = $this->get(route('reviews', ['category' => 'incense']));

        $response->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('<p class="toolbar__count">1 değerlendirmeden 1 tanesi</p>', false)
            ->assertSee('<input type="hidden" name="category" value="incense">', false)
            ->assertSee('Sakinleştirici')
            ->assertDontSee('Tam kış kokusu')
            ->assertSee('aria-current="page">Tütsü</a>', false);
    }

    public function test_the_photos_chip_shows_only_reviews_with_photos(): void
    {
        $response = $this->get(route('reviews', ['photos' => 1]));

        $response->assertOk()
            ->assertSee('<p class="toolbar__count">5 değerlendirmeden 5 tanesi</p>', false)
            ->assertSee('aria-current="page">Fotoğraflı</a>', false)
            ->assertDontSee('Banyoda harika</h3><p>Çubukları', false);

        $this->assertSame(5, substr_count((string) $response->getContent(), '<ul class="review__photos"'));
    }

    public function test_a_distribution_row_filters_by_rating(): void
    {
        $this->get(route('reviews', ['rating' => 3]))
            ->assertOk()
            ->assertSee('<p class="toolbar__count">1 değerlendirmeden 1 tanesi</p>', false)
            ->assertSee('Keşke büyük boyu olsaydı')
            ->assertSee('href="'.route('reviews', ['rating' => 3]).'#rv-list" aria-current="true"', false)
            ->assertDontSee('Tam kış kokusu');
    }

    public function test_the_reviews_can_be_ordered_by_helpfulness(): void
    {
        $this->get(route('reviews', ['sort' => 'helpful']))
            ->assertOk()
            ->assertSee('<option value="helpful" selected>', false)
            ->assertSeeInOrder(['id="rv-12"', 'id="rv-1"', 'id="rv-15"'], false);
    }

    public function test_an_unknown_filter_or_order_is_ignored(): void
    {
        $this->get(route('reviews', ['category' => 'boyle-bir-tur-yok', 'rating' => 9, 'sort' => 'random']))
            ->assertOk()
            ->assertSee('<p class="toolbar__count">15 değerlendirmeden 10 tanesi</p>', false)
            ->assertSee('<option value="newest" selected>', false);
    }

    public function test_an_unpublished_review_is_not_shown(): void
    {
        Review::query()->whereKey(1)->update(['status' => ReviewStatus::Pending]);

        $this->get(route('reviews'))
            ->assertOk()
            ->assertDontSee('Tam kış kokusu')
            ->assertSee('14 değerlendirme');
    }

    public function test_a_choice_without_reviews_says_so(): void
    {
        Review::query()->where('rating', 3)->update(['status' => ReviewStatus::Pending]);

        $this->get(route('reviews', ['rating' => 3]))
            ->assertOk()
            ->assertSee('Bu Seçime Uyan Değerlendirme Yok')
            ->assertDontSee('class="toolbar"', false);
    }

    public function test_a_helpful_answer_is_counted_once(): void
    {
        $this->from(route('reviews'))
            ->post(route('reviews.helpful'), ['helpful' => 'rv-1'])
            ->assertStatus(303)
            ->assertRedirect(route('reviews').'#rv-1');

        $this->from(route('reviews'))->post(route('reviews.helpful'), ['unhelpful' => 'rv-1'])->assertStatus(303);

        $review = Review::query()->findOrFail(1);
        $this->assertSame(25, $review->helpful_count);
        $this->assertSame(0, $review->unhelpful_count);
    }

    public function test_a_helpful_answer_needs_a_published_review(): void
    {
        Review::query()->whereKey(2)->update(['status' => ReviewStatus::Pending]);

        $this->post(route('reviews.helpful'), ['helpful' => 'rv-2'])->assertNotFound();
        $this->from(route('reviews'))->post(route('reviews.helpful'), ['helpful' => 'yorum'])->assertSessionHasErrors('helpful');
    }
}
