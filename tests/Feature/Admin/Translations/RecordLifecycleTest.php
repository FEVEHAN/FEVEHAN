<?php

namespace Tests\Feature\Admin\Translations;

use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Policies\Widgets\AgreementsTable;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\ScentNotes\Pages\ListScentNotes;
use App\Filament\Resources\Scents\Pages\ListScents;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Models\AdminDraft;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Slug;
use App\Support\Localization\Locales;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Admin\Translations\Concerns\FullyTranslatedRecords;
use Tests\Feature\Admin\Translations\Concerns\SnapshotsTranslations;
use Tests\TestCase;

/**
 * What happens to a record's two languages outside the plain save: a copy,
 * the trash and the way back, a draft, a bulk action, the rich editor; and
 * the list filter that shows what is not translated yet.
 */
class RecordLifecycleTest extends TestCase
{
    use ActsAsPanelUser, FullyTranslatedRecords, RefreshDatabase, SnapshotsTranslations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    public function test_a_copy_carries_both_languages_each_with_its_own_word_for_a_copy(): void
    {
        $records = $this->fullyTranslatedRecords();

        foreach ([[EditCampaign::class, $records['campaigns']['record'], 'name'], [EditBlogPost::class, $records['blog_posts']['record'], 'title']] as [$page, $record, $title]) {
            /** @var Model $record */
            Livewire::test($page, ['record' => $record->getRouteKey()])->callAction('duplicate')->assertNotified();

            $copy = $record::query()->latest('id')->firstOrFail();

            $this->assertFalse($copy->is($record));
            $this->assertSame($record->translate($title, 'tr').' (kopya)', $copy->translate($title, 'tr', false));
            $this->assertSame($record->translate($title, 'en').' (copy)', $copy->translate($title, 'en', false));
            $this->assertSame($record->translate('slug', 'tr').'-kopya', $copy->translate('slug', 'tr', false));
            $this->assertSame($record->translate('slug', 'en').'-copy', $copy->translate('slug', 'en', false));

            foreach (array_diff($record->getTranslatableAttributes(), [$title, 'slug']) as $attribute) {
                $this->assertSame($record->getTranslations($attribute), $copy->getTranslations($attribute), $record::class.' '.$attribute);
            }
        }

        $this->assertSame(
            $records['blog_posts']['record']->getAttribute('video'),
            BlogPost::query()->latest('id')->firstOrFail()->getAttribute('video'),
        );
    }

    public function test_the_trash_and_the_way_back_keep_both_languages_and_both_addresses(): void
    {
        /** @var Product $product */
        $product = $this->fullyTranslatedRecords()['products']['record'];
        $before = $this->snapshot(['products', 'product_variants', 'slugs']);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->callAction(DeleteAction::class);

        $this->assertSoftDeleted($product);
        $this->assertSame(0, Slug::query()->where('sluggable_id', $product->getKey())->where('sluggable_type', $product->getMorphClass())->count());

        Livewire::test(ViewProduct::class, ['record' => $product->getKey()])->callAction(RestoreAction::class);

        $after = $this->snapshot(['products', 'product_variants', 'slugs']);
        $address = fn (array $rows): array => collect($rows)->map(fn (array $row): string => $row['locale'].':'.$row['slug'].':'.$row['sluggable_type'].':'.$row['sluggable_id'])->sort()->values()->all();

        $this->assertNotSoftDeleted($product);
        $this->assertSame($before['products'], $after['products']);
        $this->assertSame($before['product_variants'], $after['product_variants']);
        $this->assertSame($address($before['slugs']), $address($after['slugs']));
    }

    public function test_a_draft_keeps_the_english_that_was_typed_and_a_save_stores_both_languages(): void
    {
        $post = BlogPost::factory()->create();
        $turkish = $post->translate('title', 'tr');

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->set('data.title.en', 'An English Title Typed Into a Draft')
            ->call('saveDraft')
            ->assertReturned(true);

        $this->assertSame('An English Title Typed Into a Draft', AdminDraft::query()->firstOrFail()->data['title']['en']);
        $this->assertNotSame('An English Title Typed Into a Draft', $post->refresh()->translate('title', 'en'));

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->assertSet('data.title.en', 'An English Title Typed Into a Draft')
            ->assertSet('data.title.tr', $turkish)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['tr' => $turkish, 'en' => 'An English Title Typed Into a Draft'], $post->refresh()->getTranslations('title'));
    }

    public function test_a_bulk_action_touches_no_translated_text(): void
    {
        /** @var Product $product */
        $product = $this->fullyTranslatedRecords()['products']['record'];
        $before = $this->snapshot(['products', 'product_variants', 'slugs', 'slug_redirects']);

        Livewire::test(ListProducts::class)
            ->selectTableRecords([$product->getKey()])
            ->callAction(TestAction::make('archive')->table()->bulk());

        $changed = $this->differences($before, $this->snapshot(['products', 'product_variants', 'slugs', 'slug_redirects']));

        $this->assertSame(["products#{$product->getKey()}.status: 'active' → 'archived'"], $changed);
    }

    public function test_the_rich_editor_keeps_an_english_bodys_structure_tokens_and_links(): void
    {
        $english = '<h2 id="m1">1. Seller</h2><p><strong>Seller:</strong> [[company.legal_name]], [[company.address]]</p>'
            .'<h3 id="contact">Contact</h3><p>See the <a href="/en/faq/">questions</a>, the <a href="/en/blog/how-to-trim-a-wick/#m2">article</a> and <a href="https://example.com/standard">the standard</a>; 500,00'."\u{A0}".'TL.</p>'
            .'<div class="table-wrap"><table class="table"><caption class="visually-hidden">Contact</caption><thead><tr><th scope="col">Channel</th><th scope="col">Hours</th></tr></thead><tbody><tr><td>Email</td><td>09:00–18:00</td></tr></tbody></table></div>'
            .'<ul><li><p>First</p></li><li><p>Second</p></li></ul><blockquote><p>A quotation.</p></blockquote>';
        $turkish = '<h2 id="m1">1. Satıcı</h2><p>[[company.legal_name]] için <a href="/sikca-sorulanlar/">sorular</a>.</p>';

        $page = Page::factory()->create(['key' => 'terms', 'body' => ['tr' => $turkish, 'en' => $english]]);

        /* Untouched: byte for byte. */
        Livewire::test(EditPage::class, ['record' => 'terms'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['tr' => $turkish, 'en' => $english], $page->refresh()->getTranslations('body'));

        /* Typed again through the editor: the same text comes out; a heading without an anchor gets one. */
        Livewire::test(EditPage::class, ['record' => 'terms'])
            ->fillForm(['body' => ['tr' => $turkish, 'en' => $english.'<h2>New Section</h2><p>See <a href="/en/candles/">candles</a>.</p>']])
            ->call('save')
            ->assertHasNoFormErrors();

        $stored = $page->refresh()->getTranslations('body');

        $this->assertSame($turkish, $stored['tr']);
        $this->assertSame($english.'<h2 id="new-section">New Section</h2><p>See <a href="/en/candles/">candles</a>.</p>', $stored['en']);
        $this->assertStringNotContainsString('/sikca-sorulanlar/', $stored['en']);
    }

    public function test_the_lists_show_what_has_no_english_yet(): void
    {
        $lists = [
            'products' => ListProducts::class,
            'categories' => ListCategories::class,
            'scents' => ListScents::class,
            'scent_notes' => ListScentNotes::class,
            'blog_posts' => ListBlogPosts::class,
            'campaigns' => ListCampaigns::class,
            'pages' => AgreementsTable::class,
        ];
        $records = $this->fullyTranslatedRecords();

        foreach ($lists as $name => $list) {
            /** @var Model $record */
            $record = $records[$name]['record'];
            $text = $records[$name]['text'];

            $this->assertSame([], MissingTranslationFilter::missing($record, 'en'), $name);

            Livewire::test($list)
                ->assertCanSeeTableRecords([$record])
                ->filterTable('missing_en')
                ->assertCanNotSeeTableRecords([$record]);

            /* One text loses its English: an emptied one, then one whose key is gone. */
            foreach ([['tr' => 'Türkçe metin', 'en' => ''], ['tr' => 'Türkçe metin']] as $value) {
                DB::table($record->getTable())->where('id', $record->getKey())->update([$text => json_encode($value)]);

                $this->assertSame([$text], MissingTranslationFilter::missing($record->refresh(), 'en'), $name);

                Livewire::test($list)->filterTable('missing_en')->assertCanSeeTableRecords([$record]);
            }
        }
    }

    public function test_the_filter_is_named_after_the_language_and_is_gone_when_turkish_is_the_only_language(): void
    {
        $filter = Livewire::test(ListProducts::class)->instance()->getTable()->getFilter('missing_en');

        $this->assertSame('İngilizce Çevirisi Eksik', $filter?->getLabel());

        Setting::put('languages', ['en' => ['name' => 'English', 'region' => 'International', 'active' => false]]);
        Locales::reset();

        $this->assertNull(Livewire::test(ListProducts::class)->instance()->getTable()->getFilter('missing_en'));
        $this->assertSame([], MissingTranslationFilter::all());
    }

    public function test_a_campaign_keeps_each_languages_own_button_address(): void
    {
        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])
            ->set('data.cta_url.en', '/en/gifts/')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['tr' => '/mum/', 'en' => '/en/gifts/'], $campaign->refresh()->getTranslations('cta_url'));
    }
}
