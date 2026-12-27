<?php

namespace Tests\Feature\Seo;

use App\Enums\ProductType;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * One record, one page per language, never a redirect between its
 * addresses: an address written with the other language's slug, or with a
 * slug the record no longer has, answers 200 in the language of the
 * address and names the record's own address in that language as canonical.
 */
class OtherLanguageSlugTest extends TestCase
{
    use RefreshDatabase, RequestsSlashAddresses;

    public function test_a_product_answers_both_slugs_in_the_language_of_the_address(): void
    {
        Product::factory()->withDefaultVariant()->create([
            'name' => ['tr' => 'Sedir Mumu', 'en' => 'Cedar Candle'],
            'slug' => ['tr' => 'sedir-mumu', 'en' => 'cedar-candle'],
        ]);

        $this->assertPage('/sedir-mumu/', 'tr', '/sedir-mumu/')->assertSee('Sedir Mumu');
        $this->assertPage('/en/cedar-candle/', 'en', '/en/cedar-candle/')->assertSee('Cedar Candle');
        $this->assertPage('/en/sedir-mumu/', 'en', '/en/cedar-candle/')
            ->assertSee('Cedar Candle')
            ->assertSee('<link rel="alternate" hreflang="tr" href="'.shop_url('/sedir-mumu/').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.shop_url('/en/cedar-candle/').'">', false)
            ->assertSee('<meta property="og:url" content="'.shop_url('/en/cedar-candle/').'">', false)
            ->assertSee('<link rel="alternate" type="text/markdown" href="'.shop_url('/en/cedar-candle/index.md').'">', false)
            ->assertDontSee('name="robots"', false);
        $this->assertPage('/cedar-candle/', 'tr', '/sedir-mumu/')->assertSee('Sedir Mumu');
    }

    public function test_a_slug_of_the_addresss_own_language_wins_over_another_languages(): void
    {
        Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Gül Mumu', 'en' => 'Rose Candle'], 'slug' => ['tr' => 'gul-mumu', 'en' => 'rosa']]);
        $incense = Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Rosa Tütsü', 'en' => 'Rosa Incense'], 'slug' => ['tr' => 'rosa-tutsu', 'en' => 'rosa-incense']]);

        /*
         * Saving no longer lets two records hold one word (HasRootSlug: a slug is unique in every language), so
         * the clash is written as rows from before that rule: the resolver still answers each language its own.
         */
        DB::table('products')->where('id', $incense->getKey())->update(['slug' => json_encode(['tr' => 'rosa', 'en' => 'rosa-incense'])]);
        DB::table('slugs')->where('sluggable_id', $incense->getKey())->where('sluggable_type', $incense->getMorphClass())->where('locale', 'tr')->update(['slug' => 'rosa']);

        $this->assertPage('/rosa/', 'tr', '/rosa/')->assertSee('Rosa Tütsü');
        $this->assertPage('/en/rosa/', 'en', '/en/rosa/')->assertSee('Rose Candle');
    }

    public function test_a_record_with_no_english_answers_its_turkish_slug_under_en_and_names_the_turkish_page(): void
    {
        Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Kış Bahçesi'], 'slug' => ['tr' => 'kis-bahcesi']]);

        $this->assertPage('/en/kis-bahcesi/', 'en', '/kis-bahcesi/')->assertSee('Kış Bahçesi');
    }

    public function test_an_old_slug_moves_to_the_new_address_in_both_languages(): void
    {
        $product = Product::factory()->withDefaultVariant()->create([
            'name' => ['tr' => 'Sedir Mumu', 'en' => 'Cedar Candle'],
            'slug' => ['tr' => 'sedir-mumu', 'en' => 'cedar-candle'],
        ]);
        $product->setTranslations('slug', ['tr' => 'sedir-agaci-mumu', 'en' => 'cedarwood-candle']);
        $product->save();

        $this->get('/sedir-mumu/')->assertStatus(301)->assertRedirect('/sedir-agaci-mumu/');
        $this->get('/en/cedar-candle/')->assertStatus(301)->assertRedirect('/en/cedarwood-candle/');
        $this->get('/en/sedir-mumu/')->assertStatus(301)->assertRedirect('/en/cedarwood-candle/');
        $this->get('/cedar-candle/')->assertStatus(301)->assertRedirect('/sedir-agaci-mumu/');
    }

    public function test_a_category_and_its_subcategory_answer_every_mix_of_slugs(): void
    {
        $parent = Category::factory()->create(['name' => ['tr' => 'Mum', 'en' => 'Candles'], 'slug' => ['tr' => 'mum', 'en' => 'candles']]);
        Category::factory()->childOf($parent)->create(['name' => ['tr' => 'Soya Mumları', 'en' => 'Soy Candles'], 'slug' => ['tr' => 'soya-mumlari', 'en' => 'soy-candles']]);

        $this->assertPage('/en/mum/', 'en', '/en/candles/')->assertSee('Candles');
        $this->assertPage('/candles/', 'tr', '/mum/');

        foreach (['/en/mum/soya-mumlari/', '/en/candles/soya-mumlari/', '/en/mum/soy-candles/', '/en/soy-candles/', '/en/soya-mumlari/'] as $address) {
            $this->assertPage($address, 'en', '/en/candles/soy-candles/')->assertSee('Soy Candles');
        }

        foreach (['/candles/soy-candles/', '/mum/soy-candles/', '/candles/soya-mumlari/', '/soya-mumlari/', '/soy-candles/'] as $address) {
            $this->assertPage($address, 'tr', '/mum/soya-mumlari/')->assertSee('Soya Mumları');
        }
    }

    public function test_a_subcategory_under_another_parent_is_still_not_found(): void
    {
        $parent = Category::factory()->create(['slug' => ['tr' => 'mum', 'en' => 'candles']]);
        Category::factory()->create(['slug' => ['tr' => 'tutsu', 'en' => 'incense']]);
        Category::factory()->childOf($parent)->create(['slug' => ['tr' => 'soya-mumlari', 'en' => 'soy-candles']]);

        $this->get('/tutsu/soya-mumlari/')->assertNotFound();
        $this->get('/en/tutsu/soy-candles/')->assertNotFound();
    }

    public function test_filter_words_of_the_other_language_list_the_same_products(): void
    {
        $category = Category::factory()->create(['name' => ['tr' => 'Mum', 'en' => 'Candles'], 'slug' => ['tr' => 'mum', 'en' => 'candles']]);
        Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Sedir Mumu', 'en' => 'Cedar Candle'], 'category_id' => $category->getKey()]);

        foreach (['/en/candles/cheapest-first/', '/en/candles/once-en-ucuz/', '/en/mum/once-en-ucuz/', '/en/candles/stoktakiler/cheapest-first/'] as $address) {
            $this->assertPage($address, 'en', '/en/candles/')
                ->assertSee('Cedar Candle')
                ->assertSee('<meta name="robots" content="noindex, follow">', false);
        }

        foreach (['/mum/once-en-ucuz/', '/mum/cheapest-first/', '/candles/cheapest-first/', '/mum/in-stock/once-en-ucuz/'] as $address) {
            $this->assertPage($address, 'tr', '/mum/')
                ->assertSee('Sedir Mumu')
                ->assertSee('<meta name="robots" content="noindex, follow">', false);
        }

        $this->get('/mum/boyle-bir-kelime-yok/')->assertNotFound();
    }

    public function test_a_scent_collection_a_scent_family_and_a_scent_note_answer_both_slugs(): void
    {
        $family = ScentFamily::factory()->create();
        $scent = Scent::factory()->create(['slug' => ['tr' => 'amber-ve-sedir-kokusu', 'en' => 'amber-and-cedar-scent']]);
        Product::factory()->ofType(ProductType::Candle)->withDefaultVariant()->create(['scent_id' => $scent->getKey()]);
        Product::factory()->ofType(ProductType::RoomSpray)->withDefaultVariant()->create(['scent_id' => $scent->getKey()]);
        ScentNote::factory()->create(['name' => ['tr' => 'Sedir', 'en' => 'Cedar'], 'slug' => ['tr' => 'sedir', 'en' => 'cedar']]);

        $this->assertPage('/en/amber-ve-sedir-kokusu/', 'en', '/en/amber-and-cedar-scent/');
        $this->assertPage('/amber-and-cedar-scent/', 'tr', '/amber-ve-sedir-kokusu/');

        $this->assertPage('/en/'.$family->slugFor('tr').'/', 'en', '/en/'.$family->slugFor('en').'/');
        $this->assertPage('/'.$family->slugFor('en').'/', 'tr', '/'.$family->slugFor('tr').'/');

        $this->assertPage('/en/sedir/', 'en', '/en/cedar/')->assertSee('Cedar');
        $this->assertPage('/cedar/', 'tr', '/sedir/')->assertSee('Sedir');
    }

    public function test_a_blog_post_a_topic_and_an_author_answer_both_slugs(): void
    {
        $topic = BlogCategory::factory()->create(['name' => ['tr' => 'Bakım', 'en' => 'Care'], 'slug' => ['tr' => 'bakim', 'en' => 'care']]);
        $author = Author::factory()->create(['slug' => ['tr' => 'atolye-ekibi', 'en' => 'workshop-team']]);
        BlogPost::factory()->create([
            'title' => ['tr' => 'Fitil Nasıl Kesilir', 'en' => 'How to Trim a Wick'],
            'slug' => ['tr' => 'fitil-nasil-kesilir', 'en' => 'how-to-trim-a-wick'],
            'blog_category_id' => $topic->getKey(),
            'author_id' => $author->getKey(),
            'published_at' => now()->subDay(),
        ]);

        $this->assertPage('/en/blog/fitil-nasil-kesilir/', 'en', '/en/blog/how-to-trim-a-wick/')->assertSee('How to Trim a Wick');
        $this->assertPage('/blog/how-to-trim-a-wick/', 'tr', '/blog/fitil-nasil-kesilir/')->assertSee('Fitil Nasıl Kesilir');

        $this->assertPage('/en/blog/bakim/', 'en', '/en/blog/care/');
        $this->assertPage('/blog/care/', 'tr', '/blog/bakim/');

        $this->assertPage('/en/blog/atolye-ekibi/', 'en', '/en/blog/workshop-team/');
        $this->assertPage('/blog/workshop-team/', 'tr', '/blog/atolye-ekibi/');
    }

    public function test_an_ended_campaign_answers_both_slugs(): void
    {
        Campaign::factory()->ended()->create(['slug' => ['tr' => 'bahar-indirimi', 'en' => 'spring-sale']]);

        $this->assertPage('/en/offers/bahar-indirimi/', 'en', '/en/offers/spring-sale/');
        $this->assertPage('/kampanyalar/spring-sale/', 'tr', '/kampanyalar/bahar-indirimi/');
    }

    public function test_the_markdown_mirror_of_an_address_with_the_other_slug_is_the_records_own(): void
    {
        Product::factory()->withDefaultVariant()->create([
            'name' => ['tr' => 'Sedir Mumu', 'en' => 'Cedar Candle'],
            'slug' => ['tr' => 'sedir-mumu', 'en' => 'cedar-candle'],
        ]);

        $response = $this->get('/en/sedir-mumu/index.md')->assertOk();

        $this->assertNull($response->headers->get('Location'));
        $this->assertSame('<'.shop_url('/en/cedar-candle/').'>; rel="canonical"', $response->headers->get('Link'));
        $response->assertSee('Cedar Candle');
    }

    /** 200 with no redirect, in the language of the address, canonical the record's own address there. */
    private function assertPage(string $address, string $locale, string $canonical): TestResponse
    {
        $response = $this->get($address)->assertOk();

        $this->assertNull($response->headers->get('Location'), $address.' redirects.');

        return $response
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url($canonical).'">', false);
    }
}
