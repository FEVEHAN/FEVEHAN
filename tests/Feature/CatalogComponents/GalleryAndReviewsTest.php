<?php

namespace Tests\Feature\CatalogComponents;

use App\Models\Product;
use Illuminate\Support\Fluent;
use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class GalleryAndReviewsTest extends TestCase
{
    use BuildsCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_a_gallery_without_photos_draws_the_two_mockups(): void
    {
        $html = $this->squish((string) $this->blade('<x-gallery :product="$product" />', ['product' => $this->product()]));

        $this->assertStringStartsWith(
            '<div class="gallery gallery--strip" role="group" aria-roledescription="galeri" aria-label="Amber ve Sedir Kokulu Mum görselleri"><div class="gallery__viewport">'
            .'<ul class="gallery__track" role="list" tabindex="0" aria-label="Görseller, kaydırarak gezin">',
            $html,
        );
        $this->assertStringContainsString(
            '<li class="gallery__slide" id="lightbox-slide-1"><button class="gallery__zoom" type="button" command="show-modal" commandfor="lightbox" data-gallery-index="0" aria-label="Görsel 1, büyüt">',
            $html,
        );
        $this->assertStringContainsString('mockup--jar mockup--amber', $html);
        $this->assertStringContainsString('mockup--stone', $html);
        $this->assertStringContainsString('<p class="gallery__counter" aria-hidden="true" data-gallery-counter>1 / 2</p>', $html);
        $this->assertStringContainsString('<div class="gallery__nav js-only">', $html);
        $this->assertStringContainsString('<li><a class="gallery__thumb" href="#lightbox-slide-1" aria-current="true" aria-label="Görsel 1">', $html);
        $this->assertStringContainsString('<li><a class="gallery__thumb" href="#lightbox-slide-2" aria-label="Görsel 2">', $html);
    }

    public function test_the_gallery_layouts(): void
    {
        $images = collect(range(1, 3))->map(fn (int $index) => new Fluent(['path' => "/assets/media/amber-ve-sedir-{$index}.png", 'alt' => "Fotoğraf {$index}", 'sort' => $index]));
        $product = $this->product(['images' => $images]);

        $grid = (string) $this->blade('<x-gallery :product="$product" layout="grid" />', ['product' => $product]);

        $this->assertStringContainsString('<div class="gallery gallery--grid"', $grid);
        $this->assertSame(3, substr_count($grid, 'class="gallery__slide"'));
        $this->assertStringNotContainsString('gallery__nav', $grid);

        $single = (string) $this->blade('<x-gallery :product="$product" layout="single" />', ['product' => $product]);

        $this->assertStringContainsString('<div class="gallery gallery--single"', $single);
        $this->assertSame(1, substr_count($single, 'class="gallery__slide"'));
        $this->assertStringContainsString('aria-label="Görsel"', $single);
        $this->assertStringNotContainsString('gallery__thumbs', $single);
        $this->assertStringNotContainsString('gallery__counter', $single);

        $this->blade('<x-gallery :product="$product" layout="unknown" />', ['product' => $product])->assertSee('gallery gallery--strip', false);
    }

    public function test_the_lightbox_names_each_image(): void
    {
        $html = $this->squish((string) $this->blade('<x-lightbox :product="$product" />', ['product' => $this->product()]));

        $this->assertStringStartsWith('<dialog class="lightbox" id="lightbox" aria-label="Amber ve Sedir Kokulu Mum görselleri" closedby="any" data-lightbox>', $html);
        $this->assertStringContainsString('<p class="overlay__title">Amber ve Sedir Kokulu Mum<span class="lightbox__counter" aria-hidden="true" data-lightbox-counter>1 / 2</span></p>', $html);
        $this->assertStringContainsString('command="close"', $html);
        $this->assertStringContainsString('aria-label="Görsel 1 / 2"', $html);
        $this->assertStringContainsString('<div class="lightbox__nav js-only">', $html);
    }

    public function test_the_product_video_is_the_last_slide_and_plays_in_the_viewer(): void
    {
        $product = new Product(['name' => ['tr' => 'Amber'], 'shape' => 'jar', 'tone' => 'amber', 'video' => ['src' => 'products/videos/a.mp4', 'poster' => 'products/videos/a.jpg', 'captions' => null]]);
        $product->setRelation('images', collect());

        $html = $this->squish((string) $this->blade('<x-gallery :product="$product" /><x-lightbox :product="$product" />', ['product' => $product]));

        $this->assertStringContainsString('data-gallery-index="2" aria-label="Videoyu oynat"><img class="gallery__still"', $html);
        $this->assertStringContainsString('data-gallery-counter>1 / 3</p>', $html);
        $this->assertStringContainsString('/storage/products/videos/a.mp4" poster="', $html);
        $this->assertStringNotContainsString('<track', $html);
    }

    public function test_a_review_written_for_a_reward_says_so_beside_the_verified_mark(): void
    {
        $product = $this->product(['rating_avg' => 4.5, 'rating_count' => 4]);
        $reviews = [
            $this->review(['rewarded_points' => 25]),
            $this->review(['id' => 8, 'author_name' => 'Deniz A.', 'reward_coupon_id' => 3, 'variant_name' => null]),
            $this->review(['id' => 9, 'author_name' => 'Mert K.', 'rewarded_points' => 50, 'reward_coupon_id' => 4, 'is_verified' => false, 'variant_name' => null]),
            $this->review(['id' => 10, 'author_name' => 'Selin Y.', 'rewarded_points' => 0, 'reward_coupon_id' => null, 'variant_name' => null]),
        ];

        $html = $this->squish((string) $this->blade('<x-reviews :product="$product" :reviews="$reviews" />', ['product' => $product, 'reviews' => $reviews]));
        $mark = fn (string $icon, string $text): string => '<span class="review__verified"><svg class="icon icon--xs" aria-hidden="true"><use href="'.asset('assets/icons.svg').'#'.$icon.'"></use></svg>'.$text.'</span>';

        $this->assertStringContainsString('Ayşe T.</span> · 220 g</p>'.$mark('verified', 'Doğrulanmış alıcı').$mark('gift', 'Puan karşılığı yazıldı').'<form', $html);
        $this->assertStringContainsString('Deniz A.</span></p>'.$mark('verified', 'Doğrulanmış alıcı').$mark('gift', 'Kupon karşılığı yazıldı').'<form', $html);
        $this->assertStringContainsString('Mert K.</span></p>'.$mark('gift', 'Puan ve kupon karşılığı yazıldı').'<form', $html);
        $this->assertStringContainsString('Selin Y.</span></p>'.$mark('verified', 'Doğrulanmış alıcı').'<form', $html);
    }

    public function test_reviews_summarise_and_list_with_votes_and_reports(): void
    {
        $product = $this->product(['rating_avg' => 4.5, 'rating_count' => 2]);
        $reviews = [
            $this->review(['photos' => ['/assets/media/amber-ve-sedir-1.png'], 'reply' => 'Teşekkür ederiz.']),
            $this->review(['id' => 8, 'author_name' => 'Deniz A.', 'rating' => 4, 'title' => null, 'is_verified' => false, 'variant_name' => null]),
        ];

        $html = $this->squish((string) $this->blade('<x-reviews :product="$product" :reviews="$reviews" />', ['product' => $product, 'reviews' => $reviews]));

        $this->assertStringStartsWith('<section class="reviews" aria-labelledby="reviews-title">', $html);
        $this->assertStringContainsString('<div class="review-summary__score"><span class="review-summary__value">4,5</span><span class="rating rating--lg"><span class="rating__stars" data-rating="4.5" aria-hidden="true">', $html);
        $this->assertStringContainsString('<a class="distribution__row" href="?rating=5#reviews-title"><span>5 Yıldız</span><progress class="progress__bar" max="2" value="1" aria-hidden="true"></progress>', $html);
        $this->assertStringContainsString('<span class="distribution__count">1<span class="visually-hidden"> değerlendirme</span></span>', $html);
        $this->assertStringContainsString('<p class="toolbar__count">2 değerlendirmeden 2 tanesi</p>', $html);
        $this->assertStringContainsString('<div class="lazy" data-lazy><noscript><ul class="review-list" role="list">', $html);
        $this->assertStringContainsString('<h3 class="review__title">Evi sardı</h3>', $html);
        $this->assertStringContainsString('<span class="review__meta">2 Kasım 2026</span>', $html);
        $this->assertStringContainsString('aria-label="Ayşe T. fotoğrafı 1, büyüt"', $html);
        $this->assertStringContainsString('<dialog class="lightbox" id="review-7-photos" aria-label="Ayşe T. fotoğrafları"', $html);
        $this->assertStringContainsString('<p class="review__meta"><span class="review__author">Ayşe T.</span> · 220 g</p><span class="review__verified">', $html);
        $this->assertStringContainsString('<p class="review__meta"><span class="review__author">Deniz A.</span></p><form', $html);
        $this->assertStringContainsString('<div class="review__reply"><p class="review__reply-title">Mağaza yanıtı</p><p>Teşekkür ederiz.</p></div>', $html);
        $this->assertStringContainsString('<form class="review__footer" action="https://shop.test/amber-ve-sedir-kokulu-mum#reviews-title" method="post" data-helpful>', $html);
        $this->assertStringContainsString('<input type="hidden" name="review" value="review-7">', $html);
        $this->assertStringContainsString('Evet<span class="visually-hidden">, Bu Değerlendirme Faydalı</span> (12)', $html);
        $this->assertStringContainsString('Hayır<span class="visually-hidden">, Faydalı Değil</span> (1)', $html);
        $this->assertStringContainsString('Bildir<span class="visually-hidden">: Ayşe T. değerlendirmesi</span>', $html);
        $this->assertStringNotContainsString('Daha Fazla Değerlendirme', $html);
    }

    public function test_more_reviews_link_to_the_next_page(): void
    {
        $product = $this->product(['rating_avg' => 4.8, 'rating_count' => 30]);

        $this->blade('<x-reviews :product="$product" :reviews="[$review]" />', ['product' => $product, 'review' => $this->review()])
            ->assertSee('Daha Fazla Değerlendirme')
            ->assertSee('href="https://shop.test/amber-ve-sedir-kokulu-mum?review_page=2#reviews-title"', false);
    }

    public function test_a_product_without_reviews_invites_the_first_one(): void
    {
        $product = $this->product(['rating_avg' => null, 'rating_count' => 0]);

        $html = $this->squish((string) $this->blade('<x-reviews :product="$product" :reviews="[]" />', ['product' => $product]));

        $this->assertStringContainsString('<div class="empty-state empty-state--compact"><div class="empty-state__icon">', $html);
        $this->assertStringContainsString('<h3 class="title-md">Henüz Değerlendirme Yok</h3>', $html);
        $this->assertStringContainsString('Değerlendirme Yaz', $html);
        $this->assertStringNotContainsString('review-summary', $html);

        $this->blade('<x-reviews :product="$product" :reviews="[]" not-yet />', ['product' => $product])
            ->assertSee('Satışa çıktıktan sonra alıcıların değerlendirmeleri burada görünecek.')
            ->assertDontSee('Değerlendirme Yaz');
    }
}
