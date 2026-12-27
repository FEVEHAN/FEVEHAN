<?php

namespace Tests\Feature\Seo;

use App\Models\Product;
use App\Models\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UntranslatedSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_record_without_an_english_slug_answers_its_turkish_one(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'sedir-mumu']]);

        $this->assertTrue($product->is(Slug::resolve('sedir-mumu', 'en')));
    }

    public function test_a_translated_record_answers_either_slug_in_either_language(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'sedir-mumu', 'en' => 'cedar-candle']]);

        $this->assertTrue($product->is(Slug::resolve('sedir-mumu', 'en')));
        $this->assertTrue($product->is(Slug::resolve('cedar-candle', 'en')));
        $this->assertTrue($product->is(Slug::resolve('cedar-candle', 'tr')));
    }

    public function test_the_languages_own_slug_wins_over_another_languages(): void
    {
        Product::factory()->create(['slug' => ['tr' => 'gul-mumu', 'en' => 'rosa']]);
        $own = Product::factory()->create(['slug' => ['tr' => 'rosa-tutsu', 'en' => 'rosa-incense']]);

        /* Saving refuses a word another record holds (HasRootSlug), so the clash is written as rows from before that rule. */
        DB::table('slugs')->where('sluggable_id', $own->getKey())->where('sluggable_type', $own->getMorphClass())->where('locale', 'tr')->update(['slug' => 'rosa']);

        $this->assertTrue($own->is(Slug::resolve('rosa', 'tr')));
    }
}
