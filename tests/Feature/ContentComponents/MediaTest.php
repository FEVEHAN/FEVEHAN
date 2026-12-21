<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\Facades\Storage;

class MediaTest extends ContentComponentTestCase
{
    private const CARD_SIZES = '(min-width: 1366px) 312px, (min-width: 1024px) calc(25vw - 30px), (min-width: 640px) calc(25vw - 38px), calc(50vw - 22px)';

    public function test_a_decorative_mockup_is_hidden_from_screen_readers(): void
    {
        $this->assertSame(
            '<span class="media media--4x5" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span>',
            $this->render('<x-media shape="jar" tone="wax" />'),
        );
    }

    public function test_a_mockup_with_alt_text_is_an_image(): void
    {
        $this->assertSame(
            '<span class="media media--1x1" role="img" aria-label="@elif.evde paylaşımı: Amber ve Sedir"><span class="mockup mockup--jar mockup--wax"><i></i></span></span>',
            $this->render('<x-media shape="jar" tone="wax" ratio="1x1" alt="@elif.evde paylaşımı: Amber ve Sedir" />'),
        );
    }

    public function test_the_lit_candle_adds_its_flame_once(): void
    {
        $this->assertSame(
            '<span class="media media--16x9" aria-hidden="true"><span class="mockup mockup--jar mockup--wax mockup--lit"><i></i></span></span>',
            $this->render('<x-media shape="jar" tone="wax" ratio="16x9" lit />'),
        );
        $this->assertSame(
            '<span class="media media--4x5" aria-hidden="true"><span class="mockup mockup--lit mockup--clay"><i></i></span></span>',
            $this->render('<x-media shape="lit" tone="clay" lit />'),
        );
    }

    public function test_a_mockup_without_shape_or_tone_falls_back_to_the_neutral_box(): void
    {
        $this->assertSame(
            '<span class="media media--3x2 card__media" aria-hidden="true"><span class="mockup mockup--box mockup--stone"><i></i></span></span>',
            $this->render('<x-media ratio="3x2" class="card__media" :image="null" />'),
        );
    }

    public function test_a_product_image_is_a_picture_with_sources_for_its_place(): void
    {
        $image = (object) [
            'path' => '/img/amber-ve-sedir-1.jpg',
            'alt' => 'Amber ve Sedir kokulu mum, ahşap masa üzerinde yanarken',
            'width' => 3000,
            'height' => 3750,
        ];
        $set = fn (string $extension): string => collect([240, 360, 480, 640, 800])
            ->map(fn (int $width): string => "/img/amber-ve-sedir-1-{$width}.{$extension} {$width}w")->implode(', ');

        $this->assertSame(
            '<span class="media media--4x5"><picture>'
            .'<source type="image/avif" srcset="'.$set('avif').'" sizes="'.self::CARD_SIZES.'">'
            .'<source type="image/webp" srcset="'.$set('webp').'" sizes="'.self::CARD_SIZES.'">'
            .'<img src="/img/amber-ve-sedir-1-640.jpg" srcset="'.$set('jpg').'" sizes="'.self::CARD_SIZES.'"'
            .' width="640" height="800" alt="Amber ve Sedir kokulu mum, ahşap masa üzerinde yanarken" loading="lazy" decoding="async">'
            .'</picture></span>',
            $this->render('<x-media :image="$image" place="card" shape="jar" tone="wax" />', ['image' => $image]),
        );
    }

    public function test_the_first_screens_largest_picture_takes_priority_and_its_focus(): void
    {
        $html = $this->render('<x-media image="/img/vitrin-1.jpg" place="hero" ratio="16x9" priority focus="top" alt="Yanan mum" />');

        $this->assertStringStartsWith('<span class="media media--16x9 media--focus-top"><picture>', $html);
        $this->assertStringContainsString('srcset="/img/vitrin-1-640.avif 640w, /img/vitrin-1-960.avif 960w, /img/vitrin-1-1280.avif 1280w, /img/vitrin-1-1600.avif 1600w, /img/vitrin-1-1920.avif 1920w, /img/vitrin-1-2560.avif 2560w" sizes="100vw"', $html);
        $this->assertStringContainsString('<img src="/img/vitrin-1-640.jpg"', $html);
        $this->assertStringContainsString('width="640" height="360" alt="Yanan mum" loading="eager" decoding="async" fetchpriority="high">', $html);
    }

    public function test_the_mockup_is_never_cropped(): void
    {
        $this->assertStringNotContainsString('media--focus-top', $this->render('<x-media shape="box" tone="clay" focus="top" />'));
    }

    public function test_a_thumbnail_falls_back_to_its_largest_file_and_a_stored_path_gets_its_address(): void
    {
        $html = $this->render('<x-media image="products/beyaz-kil-1.jpg" place="thumb-56" alt="" />');
        $base = preg_replace('/\.jpg$/', '', Storage::disk('public')->url('products/beyaz-kil-1.jpg'));

        $this->assertStringContainsString('<img src="'.$base.'-168.jpg" srcset="'.$base.'-56.jpg 56w, '.$base.'-112.jpg 112w, '.$base.'-168.jpg 168w" sizes="56px" width="168" height="210" alt=""', $html);
        $this->assertStringNotContainsString('fetchpriority', $html);
    }

    public function test_decorative_alt_overrides_the_images_own(): void
    {
        $image = ['path' => '/img/kuru-gul-1.jpg', 'alt' => 'Kuru Gül difüzör', 'width' => 2000, 'height' => 2000];

        $html = $this->render('<x-media :image="$image" alt="" ratio="1x1" />', ['image' => $image]);

        $this->assertStringContainsString('width="640" height="640" alt="" loading="lazy"', $html);
        $this->assertStringContainsString('sizes="100vw"', $html);
    }
}
