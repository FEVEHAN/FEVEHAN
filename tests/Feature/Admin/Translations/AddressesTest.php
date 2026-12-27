<?php

namespace Tests\Feature\Admin\Translations;

use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\SlugRedirects\Pages\ListSlugRedirects;
use App\Filament\Resources\SlugRedirects\SlugRedirectResource;
use App\Filament\Support\PageHelp;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Product;
use App\Models\Slug;
use App\Models\SlugRedirect;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/**
 * The address (slug) fields of the panel in both languages. An address
 * answers in either language whichever language's slug it is written with
 * (Slug::resolve, HasSectionSlug::findBySlug), so one word belongs to one
 * record: the form refuses a slug another record holds in any language and
 * names that record. A changed slug stays as an old address of its record
 * and answers 301 to the current one.
 */
class AddressesTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    private function product(string $turkish, ?string $english, string $name = 'Kış Bahçesi'): Product
    {
        return Product::factory()->withDefaultVariant()->create([
            'name' => array_filter(['tr' => $name, 'en' => $english === null ? null : 'Winter Garden']),
            'slug' => array_filter(['tr' => $turkish, 'en' => $english]),
        ]);
    }

    /** The message under the address field of a language after a save that is refused. */
    private function refused(string $page, Model $record, string $locale, string $slug): string
    {
        return (string) Livewire::test($page, ['record' => $record->getRouteKey()])
            ->set("data.slug.{$locale}", $slug)
            ->call('save')
            ->assertHasFormErrors(["slug.{$locale}"])
            ->errors()
            ->first("data.slug.{$locale}");
    }

    public function test_an_english_address_may_not_be_another_records_address_in_either_language(): void
    {
        $garden = $this->product('kis-bahcesi', 'winter-garden');
        $untranslated = $this->product('yaz-ruzgari', null, 'Yaz Rüzgârı');
        $other = $this->product('bahar-yagmuru', 'spring-rain', 'Bahar Yağmuru');
        $holder = 'Ürün “Kış Bahçesi” (#'.$garden->getKey().')';

        /* The other record's English slug, its Turkish slug, and the Turkish slug of a record that has no English one. */
        foreach (['winter-garden' => $holder, 'kis-bahcesi' => $holder, 'yaz-ruzgari' => 'Ürün “Yaz Rüzgârı” (#'.$untranslated->getKey().')'] as $slug => $record) {
            $this->assertSame("“{$slug}” adresi zaten kullanılıyor: {$record}.", $this->refused(EditProduct::class, $other, 'en', $slug));
        }

        /* The same holds for the Turkish field, and across kinds of records (they share the root). */
        $this->assertSame("“winter-garden” adresi zaten kullanılıyor: {$holder}.", $this->refused(EditProduct::class, $other, 'tr', 'winter-garden'));

        $category = Category::factory()->create();

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->set('data.slug.en', 'kis-bahcesi')
            ->call('save')
            ->assertHasFormErrors(['slug.en']);

        $this->assertSame(['tr' => 'bahar-yagmuru', 'en' => 'spring-rain'], $other->refresh()->getTranslations('slug'));
        $this->assertSame(1, Slug::query()->where('slug', 'kis-bahcesi')->count());
        $this->assertSame(1, Slug::query()->where('slug', 'winter-garden')->count());
        $this->get('/en/yaz-ruzgari/')->assertOk()->assertSee('Yaz Rüzgârı');
    }

    public function test_one_record_may_use_the_same_word_in_both_languages(): void
    {
        $product = $this->product('bahar-yagmuru', 'spring-rain');

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->set('data.slug.tr', 'amber')
            ->set('data.slug.en', 'amber')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['en' => 'amber', 'tr' => 'amber'], Slug::query()->where('sluggable_id', $product->getKey())->orderBy('locale')->pluck('slug', 'locale')->all());
        $this->get('/amber/')->assertOk();
        $this->get('/en/amber/')->assertOk();
    }

    public function test_an_english_address_follows_the_same_rules_as_a_turkish_one(): void
    {
        $product = $this->product('bahar-yagmuru', 'spring-rain');

        foreach ([
            'Spring Rain' => 'Adres yalnız küçük harf, rakam ve tire içerebilir: Spring Rain',
            'spring-rain-12345' => 'Adreste uzun sayı olamaz: spring-rain-12345. Sayıyı silin ya da ayırt edici bir kelime yazın.',
            'blog' => '“blog” adresi sitenin bir sayfasına ayrılmış; başka bir adres yazın.',
            'cart' => '“cart” adresi sitenin bir sayfasına ayrılmış; başka bir adres yazın.',
        ] as $slug => $message) {
            $this->assertSame($message, $this->refused(EditProduct::class, $product, 'en', $slug));
        }

        /* The messages are in the panel's language. */
        app()->setLocale('en');

        $this->assertSame('“blog” is reserved for a page of the site; choose another address.', $this->refused(EditProduct::class, $product, 'en', 'blog'));

        app()->setLocale('tr');

        $this->assertSame('spring-rain', $product->refresh()->translate('slug', 'en'));
    }

    public function test_the_blog_and_the_campaigns_keep_one_word_for_one_record_too(): void
    {
        $topic = BlogCategory::factory()->create(['name' => ['tr' => 'Bakım', 'en' => 'Care'], 'slug' => ['tr' => 'bakim', 'en' => 'care']]);
        $first = BlogPost::factory()->create(['slug' => ['tr' => 'fitil-nasil-kesilir', 'en' => 'how-to-trim-a-wick']]);
        $post = BlogPost::factory()->create();

        foreach (['bakim', 'care', 'fitil-nasil-kesilir', 'how-to-trim-a-wick'] as $slug) {
            Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
                ->set('data.slug.en', $slug)
                ->call('save')
                ->assertHasFormErrors(['slug.en']);
        }

        $winter = Campaign::factory()->create(['slug' => ['tr' => 'kis-kampanyasi', 'en' => 'winter-offer']]);
        $spring = Campaign::factory()->create();

        $this->assertSame(
            '“kis-kampanyasi” adresi zaten kullanılıyor: Kampanya “'.$winter->translate('name', 'tr').'” (#'.$winter->getKey().').',
            $this->refused(EditCampaign::class, $spring, 'en', 'kis-kampanyasi'),
        );

        $this->assertNotSame('bakim', $post->refresh()->translate('slug', 'en'));
        $this->assertSame([$topic->getKey()], BlogCategory::query()->where('slug->tr', 'bakim')->pluck('id')->all());
        $this->assertSame('how-to-trim-a-wick', $first->refresh()->translate('slug', 'en'));
    }

    public function test_a_changed_english_address_is_kept_as_an_old_address_that_still_shows_the_record(): void
    {
        $product = $this->product('kis-bahcesi', 'winter-garden');

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->set('data.slug.en', 'winter-orchard')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['en' => 'winter-orchard', 'tr' => 'kis-bahcesi'], Slug::query()->where('sluggable_id', $product->getKey())->orderBy('locale')->pluck('slug', 'locale')->all());

        $old = SlugRedirect::query()->where('slug', 'winter-garden')->firstOrFail();

        $this->assertSame('en', $old->locale);
        $this->assertTrue($old->sluggable->is($product));
        $this->assertSame('/winter-orchard/', SlugRedirectResource::currentAddress($old));

        /* The old address moves for good to the current one, in the language of the address. */
        $this->get('/en/winter-garden/')->assertStatus(301)->assertRedirect('/en/winter-orchard/');
        $this->get('/winter-garden/')->assertStatus(301)->assertRedirect('/kis-bahcesi/');
        $this->get('/en/winter-orchard/')->assertOk();
        $this->get('/kis-bahcesi/')->assertOk();

        /* The panel lists it as an old address and says what it does. */
        Livewire::test(ListSlugRedirects::class)
            ->assertCanSeeTableRecords([$old])
            ->assertSee('/winter-garden/')
            ->assertSee('/winter-orchard/');

        $this->assertSame('Eski Adresler', SlugRedirectResource::getPluralModelLabel());
        $this->assertStringContainsString('kalıcı olarak (301) güncel adrese yönlendirilir', PageHelp::TEXTS['SlugRedirectResource']);
    }

    public function test_an_old_address_taken_by_another_record_stops_being_an_old_address(): void
    {
        $product = $this->product('kis-bahcesi', 'winter-garden');
        $product->setTranslation('slug', 'en', 'winter-orchard')->save();

        $other = $this->product('bahar-yagmuru', 'spring-rain', 'Bahar Yağmuru');

        Livewire::test(EditProduct::class, ['record' => $other->getRouteKey()])
            ->set('data.slug.tr', 'winter-garden')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, SlugRedirect::query()->where('slug', 'winter-garden')->count());
        $this->assertMatchesRegularExpression('~rel="canonical" href="[^"]*/en/spring-rain/"~', $this->get('/en/winter-garden/')->assertOk()->getContent());
    }
}
