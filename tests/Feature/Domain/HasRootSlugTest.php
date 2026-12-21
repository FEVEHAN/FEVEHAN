<?php

namespace Tests\Feature\Domain;

use App\Models\Category;
use App\Models\Product;
use App\Models\Slug;
use App\Models\SlugRedirect;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HasRootSlugTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_saving_writes_one_slug_row_per_language(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'amber-ve-sedir', 'en' => 'amber-and-cedar']]);

        $this->assertSame($product->getKey(), Slug::resolve('amber-ve-sedir', 'tr')?->getKey());
        $this->assertSame($product->getKey(), Slug::resolve('amber-and-cedar', 'en')?->getKey());
        $this->assertSame(2, $product->rootSlugs()->count());
    }

    public function test_a_changed_slug_redirects_to_the_record(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'amber-ve-sedir', 'en' => 'amber-and-cedar']]);

        $product->update(['slug' => ['tr' => 'amber-sedir', 'en' => 'amber-and-cedar']]);

        $this->assertNull(Slug::resolve('amber-ve-sedir', 'tr'));
        $this->assertSame($product->getKey(), Slug::resolve('amber-sedir', 'tr')?->getKey());
        $this->assertSame($product->getKey(), SlugRedirect::resolve('amber-ve-sedir', 'tr')?->getKey());
        $this->assertSame(1, SlugRedirect::query()->count());
    }

    public function test_redirects_never_chain_after_several_renames(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'ilk-ad']]);

        $product->update(['slug' => ['tr' => 'ikinci-ad']]);
        $product->update(['slug' => ['tr' => 'ucuncu-ad']]);

        $this->assertSame($product->getKey(), SlugRedirect::resolve('ilk-ad', 'tr')?->getKey());
        $this->assertSame($product->getKey(), SlugRedirect::resolve('ikinci-ad', 'tr')?->getKey());
    }

    public function test_taking_back_an_old_slug_drops_its_redirect(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'beyaz-kil']]);
        $product->update(['slug' => ['tr' => 'beyaz-kil-mum']]);

        $product->update(['slug' => ['tr' => 'beyaz-kil']]);

        $this->assertNull(SlugRedirect::resolve('beyaz-kil', 'tr'));
        $this->assertSame($product->getKey(), SlugRedirect::resolve('beyaz-kil-mum', 'tr')?->getKey());
    }

    public function test_rejects_a_slug_another_record_holds_and_names_it(): void
    {
        $category = Category::factory()->create([
            'name' => ['tr' => 'Mum', 'en' => 'Candles'],
            'slug' => ['tr' => 'mum', 'en' => 'candles'],
        ]);

        try {
            Product::factory()->create(['slug' => ['tr' => 'mum']]);
            $this->fail('The duplicate slug was saved.');
        } catch (ValidationException $exception) {
            $this->assertSame(['slug.tr' => ['“mum” adresi zaten kullanılıyor: Kategori “Mum” (#'.$category->getKey().').']], $exception->errors());
        }

        $this->assertSame(0, Product::query()->count());
    }

    public function test_rejects_a_reserved_word(): void
    {
        $this->expectException(ValidationException::class);

        Product::factory()->create(['slug' => ['tr' => 'sepet']]);
    }

    public function test_rejects_a_slug_with_capitals_or_spaces(): void
    {
        $this->expectException(ValidationException::class);

        Product::factory()->create(['slug' => ['tr' => 'Amber ve Sedir']]);
    }

    public function test_rejects_a_record_without_a_turkish_slug(): void
    {
        $this->expectException(ValidationException::class);

        Product::factory()->create(['slug' => ['en' => 'amber-and-cedar']]);
    }

    public function test_deleting_the_record_frees_its_slugs(): void
    {
        $product = Product::factory()->create(['slug' => ['tr' => 'kuru-gul']]);
        $product->update(['slug' => ['tr' => 'kuru-gul-difuzor']]);

        $product->delete();

        $this->assertSame(0, Slug::query()->count());
        $this->assertSame(1, SlugRedirect::query()->count(), 'the trash keeps the old-address redirect for the restore');

        $product->forceDelete();

        $this->assertSame(0, SlugRedirect::query()->count());
    }

    public function test_a_subcategory_path_includes_its_parent(): void
    {
        $parent = Category::factory()->create(['slug' => ['tr' => 'mum', 'en' => 'candles']]);
        $child = Category::factory()->childOf($parent)->create(['slug' => ['tr' => 'soya-mumlari', 'en' => 'scented-candles']]);

        $this->assertSame('mum/soya-mumlari', $child->rootPath('tr'));
        $this->assertSame('candles/scented-candles', $child->rootPath('en'));
    }
}
