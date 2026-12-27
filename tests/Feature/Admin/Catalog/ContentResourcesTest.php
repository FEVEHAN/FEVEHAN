<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\UserRole;
use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Resources\Authors\Pages\CreateAuthor;
use App\Filament\Resources\Authors\Pages\EditAuthor;
use App\Filament\Resources\BlogCategories\BlogCategoryResource;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Page;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ContentResourcesTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_every_content_page_opens_for_the_editor_and_not_for_customers(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $post = BlogPost::factory()->create();
        $page = Page::factory()->create(['key' => 'privacy']);
        $campaign = Campaign::factory()->create();

        $this->assertStringEndsWith('/admin/pages/privacy/edit', PageResource::getUrl('edit', ['record' => $page]));

        foreach ([
            [BlogPostResource::class, $post],
            [BlogCategoryResource::class, $post->category],
            [AuthorResource::class, $post->author],
            [PageResource::class, $page],
            [CampaignResource::class, $campaign],
        ] as [$resource, $record]) {
            $this->get($resource::getUrl('index'))->assertOk();
            $this->get($resource::getUrl('create'))->assertOk();
            $this->get($resource::getUrl('view', ['record' => $record]))->assertOk();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
        }

        $this->actingAsCustomer();

        $this->get(BlogPostResource::getUrl('index'))->assertForbidden();
        $this->get(PageResource::getUrl('index'))->assertForbidden();
    }

    public function test_a_post_is_created_with_products_a_clean_body_and_its_reading_time(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $category = BlogCategory::factory()->create();
        $author = Author::factory()->create();
        $products = Product::factory()->count(2)->withDefaultVariant()->create();
        $body = '<h2>İlk Yakış</h2><p>'.str_repeat('sözcük ', 450).'</p><script>alert(1)</script><p onclick="x()">Son</p>';

        Livewire::test(CreateBlogPost::class)
            ->fillForm([
                'title' => ['tr' => 'Mum Nasıl Yakılır?', 'en' => 'How to Burn a Candle'],
                'slug' => ['tr' => 'mum-nasil-yakilir', 'en' => 'how-to-burn-a-candle'],
                'body' => ['tr' => $body, 'en' => ''],
                'summary' => ['tr' => '<ul><li>İlk yakışta yüzey kenara kadar erisin.</li></ul>'],
                'blog_category_id' => $category->getKey(),
                'author_id' => $author->getKey(),
                'product_ids' => [$products[1]->getKey(), $products[0]->getKey()],
                'inline_product_id' => $products[0]->getKey(),
                'published_at' => now()->subHour()->format('Y-m-d H:i'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = BlogPost::query()->where('slug->tr', 'mum-nasil-yakilir')->firstOrFail();
        $html = $post->getTranslations('body')['tr'];

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringContainsString('id="ilk-yakis"', $html);
        $this->assertArrayNotHasKey('en', $post->getTranslations('body'));
        $this->assertSame(3, $post->reading_minutes);
        $this->assertSame(['İlk yakışta yüzey kenara kadar erisin.'], $post->getTranslations('summary')['tr']);
        $this->assertSame([$products[1]->getKey(), $products[0]->getKey()], $post->products()->pluck('products.id')->all());
        $this->assertTrue((bool) $post->products()->whereKey($products[0]->getKey())->first()->pivot->is_inline);

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->assertFormSet(['product_ids' => [$products[1]->getKey(), $products[0]->getKey()], 'inline_product_id' => $products[0]->getKey()]);
    }

    public function test_a_post_keeps_its_video_and_places_it_after_the_chosen_block(): void
    {
        $this->actingAsAdmin();
        $post = BlogPost::factory()->create();

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm([
                'media_after' => 2,
                'video' => [
                    'src' => '/assets/video/hero-glow.webm',
                    'poster' => '/assets/video/hero-glow.jpg',
                    'captions' => '/assets/video/hero-glow.tr.vtt',
                    'title' => ['tr' => 'İlk Yakış', 'en' => ''],
                    'transcript' => ['tr' => '<p>Ses yok.</p><script>x()</script>', 'en' => ''],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $video = $post->fresh()->article_video;

        $this->assertSame(2, $post->fresh()->media_after);
        $this->assertSame('/assets/video/hero-glow.webm', $video['src']);
        $this->assertSame('İlk Yakış', $video['title']);
        $this->assertStringNotContainsString('<script', $video['transcript']);

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['video' => ['src' => '']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($post->fresh()->article_video);
    }

    public function test_a_post_may_not_take_a_topics_address_and_drafts_are_published_in_bulk(): void
    {
        $this->actingAsAdmin();
        $topic = BlogCategory::factory()->create(['slug' => ['tr' => 'mum-bakimi', 'en' => 'candle-care']]);
        $post = BlogPost::factory()->draft()->create();

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['slug' => ['tr' => 'mum-bakimi', 'en' => 'candle-care-post']])
            ->call('save')
            ->assertHasFormErrors(['slug.tr']);

        Livewire::test(ListBlogPosts::class)
            ->selectTableRecords([$post->getKey()])
            ->callAction(TestAction::make('publish')->table()->bulk());

        $this->assertNotNull($post->refresh()->published_at);
        $this->assertNotNull($topic);
    }

    public function test_an_author_keeps_its_members_and_is_not_deleted_while_it_has_posts(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateAuthor::class)
            ->fillForm([
                'name' => ['tr' => 'Atölye Ekibi', 'en' => 'Workshop Team'],
                'slug' => ['tr' => 'atolye-ekibi', 'en' => 'workshop-team'],
                'members' => ['tr' => [['name' => 'Deniz A.', 'role' => 'Kurucu', 'text' => '']], 'en' => []],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $author = Author::query()->where('slug->tr', 'atolye-ekibi')->firstOrFail();

        $this->assertSame([['name' => 'Deniz A.', 'role' => 'Kurucu', 'text' => '']], $author->getTranslations('members')['tr']);

        BlogPost::factory()->create(['author_id' => $author->getKey()]);

        Livewire::test(EditAuthor::class, ['record' => $author->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertModelExists($author);
    }

    public function test_a_new_page_version_is_written_into_the_history_and_the_body_is_cleaned(): void
    {
        $this->actingAsAdmin();
        $page = Page::factory()->create([
            'key' => 'terms',
            'version' => '1.0',
            'effective_at' => '2026-12-01',
            'history' => [['version' => '1.0', 'date' => ['tr' => '1 Aralık 2026', 'en' => '1 December 2026'], 'note' => ['tr' => 'İlk yayın']]],
        ]);

        Livewire::test(EditPage::class, ['record' => 'terms'])
            ->assertFormFieldDisabled('key')
            ->fillForm([
                'version' => '1.1',
                'effective_at' => '2026-12-18',
                'updated_label' => ['tr' => '', 'en' => ''],
                'change_note' => ['tr' => 'Cayma süresi netleşti.', 'en' => 'Withdrawal period clarified.'],
                'body' => ['tr' => '<h2 id="m1">Madde 1</h2><p>Metin</p><iframe src="https://x.test"></iframe>', 'en' => '<h2>Article 1</h2>'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $page->refresh();

        $this->assertSame('1.1', $page->version);
        $this->assertCount(2, $page->history);
        $this->assertSame('1.1', $page->history[1]['version']);
        $this->assertSame('18 Aralık 2026', $page->history[1]['date']['tr']);
        $this->assertSame('Cayma süresi netleşti.', $page->history[1]['note']['tr']);
        $this->assertSame('18 Aralık 2026', $page->getTranslations('updated_label')['tr']);
        $this->assertStringContainsString('id="m1"', $page->getTranslations('body')['tr']);
        $this->assertStringNotContainsString('iframe', $page->getTranslations('body')['tr']);
        $this->assertStringContainsString('id="article-1"', $page->getTranslations('body')['en']);
    }

    public function test_the_rich_editor_keeps_the_design_systems_markup_when_a_page_is_saved(): void
    {
        $this->actingAsAdmin();
        $html = '<h2 id="m2">2. Çerezler</h2><div class="table-wrap"><table class="table table--stack" role="table"><tbody role="rowgroup"><tr role="row"><th scope="row" role="rowheader"><code translate="no">device</code></th><td role="cell" data-label="Tür"><span class="badge badge--outline">Zorunlu</span></td></tr></tbody></table></div>';
        Page::factory()->create(['key' => 'cookies', 'body' => ['tr' => $html, 'en' => $html]]);

        Livewire::test(EditPage::class, ['record' => 'cookies'])
            ->call('save')
            ->assertHasNoFormErrors();

        $body = Page::query()->where('key', 'cookies')->firstOrFail()->getTranslations('body')['tr'];

        foreach (['id="m2"', 'class="table-wrap"', 'table--stack', 'role="rowheader"', 'scope="row"', 'translate="no"', 'data-label="Tür"', 'badge--outline'] as $kept) {
            $this->assertStringContainsString($kept, $body);
        }

        $this->assertStringContainsString('<caption class="visually-hidden">2. Çerezler</caption>', $body);
    }

    public function test_a_campaign_checks_its_dates_and_button_address(): void
    {
        $this->actingAsAdmin(UserRole::Editor);

        Livewire::test(CreateCampaign::class)
            ->fillForm([
                'name' => ['tr' => 'Kış İndirimi', 'en' => 'Winter Sale'],
                'slug' => ['tr' => 'kis-indirimi', 'en' => 'winter-sale'],
                'starts_at' => '2026-12-20 10:00',
                'ends_at' => '2026-12-10 10:00',
                'cta_url' => ['tr' => 'javascript:alert(1)', 'en' => '/en/candles/'],
            ])
            ->call('create')
            ->assertHasFormErrors(['ends_at', 'cta_url.tr']);

        Livewire::test(CreateCampaign::class)
            ->fillForm([
                'name' => ['tr' => 'Kış İndirimi', 'en' => 'Winter Sale'],
                'slug' => ['tr' => 'kis-indirimi', 'en' => 'winter-sale'],
                'starts_at' => '2026-12-10 10:00',
                'ends_at' => '2026-12-31 23:59',
                'body' => ['tr' => '<p>Tüm kış kokularında.</p>', 'en' => '<p></p>'],
                'cta_label' => ['tr' => 'Kokulara Bak', 'en' => ''],
                'cta_url' => ['tr' => '/mum/', 'en' => ''],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $campaign = Campaign::query()->where('slug->tr', 'kis-indirimi')->firstOrFail();

        $this->assertSame(['tr' => '<p>Tüm kış kokularında.</p>'], $campaign->getTranslations('body'));
        $this->assertSame(['tr' => '/mum/'], $campaign->getTranslations('cta_url'));
    }
}
