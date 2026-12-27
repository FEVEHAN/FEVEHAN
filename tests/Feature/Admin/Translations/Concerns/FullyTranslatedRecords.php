<?php

namespace Tests\Feature\Admin\Translations\Concerns;

use App\Enums\ScentFamilyKey;
use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Resources\BlogCategories\BlogCategoryResource;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\CorporatePages\CorporatePageResource;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Occasions\OccasionResource;
use App\Filament\Resources\Policies\PolicyResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\ScentFamilies\ScentFamilyResource;
use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Resources\Scents\ScentResource;
use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Occasion;
use App\Models\Page;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Filament\Forms\Components\Field;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportTesting\Testable;

/**
 * One record of every content resource with every translatable value, down
 * to the last nested leaf (page sections, note pages, guides, questions,
 * team members, the article's video), written in Turkish and in English.
 */
trait FullyTranslatedRecords
{
    /**
     * @return array<string, array{resource: class-string, record: Model, text: string}> by table; "text" is a plain translatable text of the record
     */
    protected function fullyTranslatedRecords(): array
    {
        $seo = [
            'seo_title' => ['tr' => 'Arama Başlığı', 'en' => 'Search Title'],
            'seo_description' => ['tr' => 'Arama sonucunda görünen açıklama.', 'en' => 'The description shown in search results.'],
        ];
        $faq = fn (string $locale): array => [[
            'question' => $locale === 'tr' ? 'Ne kadar dayanır?' : 'How long does it last?',
            'answer' => $locale === 'tr' ? '<p>Yaklaşık üç ay.</p>' : '<p>About three months.</p>',
        ]];
        $rows = fn (string $locale): array => [[
            'icon' => 'leaf',
            'title' => $locale === 'tr' ? 'Salon' : 'Living Room',
            'text' => $locale === 'tr' ? 'Akşam saatlerinde.' : 'In the evening.',
        ]];

        $family = ScentFamily::factory()->create([
            'key' => ScentFamilyKey::Woody,
            'name' => ['tr' => 'Odunsu', 'en' => 'Woody'],
            'neighbours' => ['spicy', 'smoky'],
            'slug' => ['tr' => 'odunsu-koku', 'en' => 'woody-scent'],
            'description' => ['tr' => 'Sıcak ve kuru kokular.', 'en' => 'Warm and dry scents.'],
        ]);

        $category = Category::factory()->create([
            'name' => ['tr' => 'Kokulu Taş', 'en' => 'Scented Stone'],
            'slug' => ['tr' => 'kokulu-tas', 'en' => 'scented-stone'],
            'description' => ['tr' => 'Taşa damlatılan kokular.', 'en' => 'Scents dripped on stone.'],
            'guide' => [
                'tr' => ['title' => 'Kokulu Taş Rehberi', 'intro' => '<p>Kısa bir giriş.</p>', 'sections' => [['id' => 'nedir', 'title' => 'Nedir?', 'html' => '<p>Gözenekli bir taştır.</p>']]],
                'en' => ['title' => 'Scented Stone Guide', 'intro' => '<p>A short introduction.</p>', 'sections' => [['id' => 'what-is-it', 'title' => 'What Is It?', 'html' => '<p>It is a porous stone.</p>']]],
            ],
            'faq' => ['tr' => $faq('tr'), 'en' => $faq('en')],
            ...$seo,
        ]);

        $scent = Scent::factory()->create([
            'name' => ['tr' => 'İncir Koleksiyonu', 'en' => 'Fig Collection'],
            'slug' => ['tr' => 'incir-koleksiyonu', 'en' => 'fig-collection'],
            'scent_family_id' => $family->getKey(),
            'content' => [
                'tr' => ['journey_intro' => 'Yeşil başlar, odunsu biter.', 'rooms' => $rows('tr'), 'story' => '<p>Bir yaz bahçesinden.</p>', 'faq' => $faq('tr')],
                'en' => ['journey_intro' => 'It opens green and ends woody.', 'rooms' => $rows('en'), 'story' => '<p>From a summer garden.</p>', 'faq' => $faq('en')],
            ],
            ...$seo,
        ]);

        $note = ScentNote::factory()->create([
            'name' => ['tr' => 'Kakule', 'en' => 'Cardamom'],
            'slug' => ['tr' => 'kakule', 'en' => 'cardamom'],
            'scent_family_id' => $family->getKey(),
            'content' => [
                'tr' => $this->notePage('tr', $rows('tr')),
                'en' => $this->notePage('en', $rows('en')),
            ],
            ...$seo,
        ]);

        $product = Product::factory()->withDefaultVariant()->create([
            'name' => ['tr' => 'Kış Bahçesi', 'en' => 'Winter Garden'],
            'slug' => ['tr' => 'kis-bahcesi', 'en' => 'winter-garden'],
            'kind_name' => ['tr' => 'Kokulu Mum', 'en' => 'Scented Candle'],
            'category_id' => $category->getKey(),
            'details' => [
                'tr' => $this->productDetails('tr'),
                'en' => $this->productDetails('en'),
            ],
            ...$seo,
        ]);
        $product->variants()->first()->update([
            'name' => ['tr' => '220 g', 'en' => '7.8 oz'],
            'burn_time' => ['tr' => '45–50 saat', 'en' => '45–50 hours'],
        ]);

        $campaign = Campaign::factory()->create([
            'name' => ['tr' => 'Bahar İndirimi', 'en' => 'Spring Offer'],
            'slug' => ['tr' => 'bahar-indirimi', 'en' => 'spring-offer'],
            'body' => ['tr' => '<p>Bütün mumlarda geçerlidir.</p>', 'en' => '<p>Valid on all candles.</p>'],
            'terms' => ['tr' => '<ul><li><p>Stoklarla sınırlıdır.</p></li></ul>', 'en' => '<ul><li><p>While stocks last.</p></li></ul>'],
            ...$seo,
        ]);

        $coupon = Coupon::factory()->create([
            'source_label' => ['tr' => 'Bahar Kampanyası', 'en' => 'Spring Campaign'],
            'description' => ['tr' => 'Mumlarda geçerli.', 'en' => 'Valid on candles.'],
        ]);

        $topic = BlogCategory::factory()->create([
            'name' => ['tr' => 'Bakım', 'en' => 'Care'],
            'slug' => ['tr' => 'bakim-yazilari', 'en' => 'care-articles'],
            'description' => ['tr' => 'Bakım yazıları.', 'en' => 'Care articles.'],
            'lead' => ['tr' => 'Kısa bakım rehberleri.', 'en' => 'Short care guides.'],
            ...$seo,
        ]);

        $author = Author::factory()->create([
            'name' => ['tr' => 'Koku Ekibi', 'en' => 'Scent Team'],
            'slug' => ['tr' => 'koku-ekibi', 'en' => 'scent-team'],
            'members' => [
                'tr' => [['name' => 'Kerem Şahin', 'role' => 'Koku Tasarımcısı', 'text' => 'Kokuları tasarlar.']],
                'en' => [['name' => 'Kerem Şahin', 'role' => 'Scent Designer', 'text' => 'Designs the scents.']],
            ],
            ...$seo,
        ]);

        $post = BlogPost::factory()->create([
            'title' => ['tr' => 'Fitil Nasıl Kesilir?', 'en' => 'How to Trim a Wick'],
            'slug' => ['tr' => 'fitil-nasil-kesilir', 'en' => 'how-to-trim-a-wick'],
            'blog_category_id' => $topic->getKey(),
            'author_id' => $author->getKey(),
            'summary' => ['tr' => ['Fitili 5 mm’de tutun.'], 'en' => ['Keep the wick at 5 mm.']],
            'video' => [
                'id' => 'v-wick',
                'src' => '/assets/video/hero-glow.webm',
                'poster' => '/assets/video/hero-glow.jpg',
                'captions' => '/assets/video/hero-glow.tr.vtt',
                'srclang' => 'tr',
                'title' => ['tr' => 'Fitil Kesimi', 'en' => 'Trimming the Wick'],
                'transcript' => ['tr' => '<p>Ses yok.</p>', 'en' => '<p>No sound.</p>'],
            ],
            ...$seo,
        ]);

        $occasion = Occasion::factory()->create();

        $policy = Page::factory()->create([
            'key' => 'terms',
            'lead' => ['tr' => 'Siteyi kullanırken geçerli olan kurallar.', 'en' => 'The rules that apply when you use the site.'],
            'summary' => ['tr' => $rows('tr'), 'en' => $rows('en')],
            'history' => [['version' => '1.0', 'date' => ['tr' => '16 Aralık 2026', 'en' => '16 December 2026'], 'note' => ['tr' => 'İlk yayın', 'en' => 'First release']]],
        ]);

        $about = Page::factory()->create([
            'key' => 'about',
            'title' => ['tr' => 'Biz Kimiz', 'en' => 'Who We Are'],
            'description' => ['tr' => 'Atölyemizin kısa hikâyesi.', 'en' => 'The short story of our workshop.'],
            'lead' => ['tr' => 'Kadıköy’de küçük bir atölyeyiz.', 'en' => 'We are a small workshop in Kadıköy.'],
            'body' => ['tr' => '<p>Ek bir paragraf.</p>', 'en' => '<p>An extra paragraph.</p>'],
            'updated_label' => null,
            'version' => null,
            'effective_at' => null,
            'history' => null,
            'sections' => ['story' => ['heading' => ['tr' => 'Bizim Hikâyemiz', 'en' => 'Our Own Story']]],
        ]);

        /* Opening a service page writes the rows of the pages that have none yet; they are there before anything is compared. */
        ServicePageResource::ensure();

        return [
            'products' => ['resource' => ProductResource::class, 'record' => $product, 'text' => 'notes_summary'],
            'categories' => ['resource' => CategoryResource::class, 'record' => $category, 'text' => 'lead'],
            'scents' => ['resource' => ScentResource::class, 'record' => $scent, 'text' => 'lead'],
            'scent_notes' => ['resource' => ScentNoteResource::class, 'record' => $note, 'text' => 'lead'],
            'scent_families' => ['resource' => ScentFamilyResource::class, 'record' => $family, 'text' => 'description'],
            'occasions' => ['resource' => OccasionResource::class, 'record' => $occasion, 'text' => 'description'],
            'campaigns' => ['resource' => CampaignResource::class, 'record' => $campaign, 'text' => 'lead'],
            'coupons' => ['resource' => CouponResource::class, 'record' => $coupon, 'text' => 'description'],
            'blog_posts' => ['resource' => BlogPostResource::class, 'record' => $post, 'text' => 'excerpt'],
            'blog_categories' => ['resource' => BlogCategoryResource::class, 'record' => $topic, 'text' => 'lead'],
            'authors' => ['resource' => AuthorResource::class, 'record' => $author, 'text' => 'bio'],
            'pages' => ['resource' => PolicyResource::class, 'record' => $policy, 'text' => 'lead'],
            'pages (service)' => ['resource' => CorporatePageResource::class, 'record' => $about, 'text' => 'lead'],
        ];
    }

    /** @return class-string the edit page of a resource */
    protected function editPage(string $resource): string
    {
        return $resource::getPages()['edit']->getPage();
    }

    /**
     * The state paths of a form's fields without "data.", a repeater row's key written as "*":
     * "name.en", "details.en.specs.*.label", "variants.*.name.en".
     *
     * @return list<string>
     */
    protected function fieldPaths(Testable $test): array
    {
        return array_values(array_unique(array_map(
            fn (Field $field): string => self::starred((string) preg_replace('/^data\./', '', $field->getStatePath())),
            array_values($test->instance()->form->getFlatFields(withHidden: true)),
        )));
    }

    /** "specs.0.label" and "specs.record-4.label" and a row's UUID → "specs.*.label". */
    protected static function starred(string $path): string
    {
        return implode('.', array_map(
            fn (string $part): string => preg_match('/^(\d+|record-\d+|[0-9a-f]{8}-[0-9a-f-]{27})$/', $part) === 1 ? '*' : $part,
            explode('.', $path),
        ));
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>
     */
    private function notePage(string $locale, array $rows): array
    {
        $tr = $locale === 'tr';

        return [
            'smell' => [$tr ? 'Sıcak, hafif limonlu bir baharat.' : 'A warm, slightly lemony spice.'],
            'character' => $tr ? 'Sıcak ve baharatlı' : 'Warm and spicy',
            'season' => $tr ? 'Sonbahar ve kış' : 'Autumn and winter',
            'profile' => ['warmth' => 4, 'sweetness' => 2, 'lasting' => 3],
            'sources' => [['name' => $tr ? 'Yeşil kakule' : 'Green cardamom', 'botanical' => 'Elettaria cardamomum', 'origin' => $tr ? 'Hindistan' : 'India', 'smell' => $tr ? 'Taze ve keskin' : 'Fresh and sharp']],
            'made' => $tr ? 'Tohumlardan buharla damıtılır.' : 'Steam-distilled from the seeds.',
            'ours' => $tr ? 'Kış mumlarımızın üst notasıdır.' : 'It is the top note of our winter candles.',
            'pairs' => [['note' => $tr ? 'Sedir' : 'Cedar', 'why' => $tr ? 'Kuru odunsu zemini sıcaklaştırır.' : 'It warms the dry woody base.']],
            'home' => $rows,
            'faq' => [['question' => $tr ? 'Kakule ağır mıdır?' : 'Is cardamom heavy?', 'answer' => $tr ? 'Hayır, hafif bir baharattır.' : 'No, it is a light spice.']],
        ];
    }

    /** @return array<string, mixed> */
    private function productDetails(string $locale): array
    {
        $tr = $locale === 'tr';

        return [
            'specs' => [['icon' => 'drop', 'label' => $tr ? 'Mum' : 'Wax', 'value' => $tr ? 'Soya ve hindistan cevizi' : 'Soy and coconut']],
            'care' => [$tr ? 'Fitili 5 mm’de tutun.' : 'Keep the wick at 5 mm.'],
            'notes' => [['tier' => 'top', 'label' => $tr ? 'Üst Notalar' : 'Top Notes', 'value' => $tr ? 'Bergamot, kakule' : 'Bergamot, cardamom']],
            'warning' => $tr ? 'Yanan mumu gözetimsiz bırakmayın.' : 'Never leave a burning candle unattended.',
            'allergens' => 'Linalool, Limonene',
            'allergens_note' => $tr ? 'Alerjik reaksiyona yol açabilir.' : 'May produce an allergic reaction.',
            'rooms_text' => $tr ? 'Salon ve çalışma odası' : 'Living room and study',
            'restock' => $tr ? 'Yeni üretim mart ayında.' : 'The next batch is due in March.',
            'safety' => 'candle',
        ];
    }
}
