<?php

namespace Tests\Feature\Blueprints;

use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/blog-posts.md */
class BlogPostsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    private function valid(array $override = []): array
    {
        return array_replace_recursive([
            'title' => ['tr' => 'Yeni Yazı', 'en' => ''],
            'slug' => ['tr' => 'yeni-yazi', 'en' => ''],
            'blog_category_id' => BlogCategory::factory()->create()->getKey(),
            'author_id' => Author::factory()->create()->getKey(),
        ], $override);
    }

    public function test_there_is_no_tag_table_or_tag_field(): void
    {
        $this->assertFalse(Schema::hasTable('blog_post_tag'));
        $this->assertFalse(Schema::hasTable('tags'));
        $this->assertFalse(Schema::hasColumn('blog_posts', 'tag_id'));
    }

    public function test_form_has_every_field_the_plan_lists(): void
    {
        $this->assertFormHasFields(CreateBlogPost::class, [
            'excerpt.tr', 'excerpt.en', 'body.tr', 'body.en', 'summary.tr', 'summary.en',
            'blog_category_id', 'author_id', 'published_at', 'revised_at', 'is_featured', 'reading_minutes',
            'cover_image', 'shape', 'tone', 'seo_title.tr', 'seo_title.en', 'seo_description.tr', 'seo_description.en',
        ]);
    }

    public function test_title_is_written_in_both_languages(): void
    {
        Livewire::test(CreateBlogPost::class)
            ->fillForm(['title' => ['tr' => 'Başlık', 'en' => 'Title'], 'slug' => ['tr' => 'baslik', 'en' => 'title']])
            ->assertFormSet(['title.tr' => 'Başlık', 'title.en' => 'Title', 'slug.tr' => 'baslik', 'slug.en' => 'title']);
    }

    public function test_title_and_author_are_required_and_reading_time_is_one_to_sixty(): void
    {
        Livewire::test(CreateBlogPost::class)
            ->fillForm(['title' => ['tr' => ''], 'slug' => ['tr' => 'a'], 'blog_category_id' => null, 'author_id' => null])
            ->call('create')
            ->assertHasFormErrors(['title.tr' => 'required', 'author_id' => 'required']);

        Livewire::test(CreateBlogPost::class)->fillForm($this->valid(['reading_minutes' => 0]))->call('create')->assertHasFormErrors(['reading_minutes']);
        Livewire::test(CreateBlogPost::class)->fillForm($this->valid(['reading_minutes' => 61]))->call('create')->assertHasFormErrors(['reading_minutes']);
        Livewire::test(CreateBlogPost::class)->fillForm($this->valid(['title' => ['tr' => str_repeat('a', 121)]]))->call('create')->assertHasFormErrors(['title.tr' => 'max']);
    }

    public function test_excerpt_is_capped_at_three_hundred_characters(): void
    {
        Livewire::test(CreateBlogPost::class)
            ->fillForm($this->valid(['excerpt' => ['tr' => str_repeat('a', 301)]]))
            ->call('create')
            ->assertHasFormErrors(['excerpt.tr' => 'max']);
    }

    public function test_a_post_may_not_use_a_category_or_author_address(): void
    {
        $category = BlogCategory::factory()->create();

        Livewire::test(CreateBlogPost::class)
            ->fillForm($this->valid(['slug' => ['tr' => $category->translate('slug', 'tr')]]))
            ->call('create')
            ->assertHasFormErrors(['slug.tr']);

        $author = Author::factory()->create();

        Livewire::test(CreateBlogPost::class)
            ->fillForm($this->valid(['slug' => ['tr' => $author->translate('slug', 'tr')]]))
            ->call('create')
            ->assertHasFormErrors(['slug.tr']);
    }

    public function test_reading_time_is_counted_from_the_body_at_two_hundred_words_a_minute_and_at_least_one(): void
    {
        Livewire::test(CreateBlogPost::class)
            ->fillForm($this->valid(['body' => ['tr' => '<p>'.str_repeat('sözcük ', 450).'</p>']]))
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(3, BlogPost::query()->where('slug->tr', 'yeni-yazi')->firstOrFail()->reading_minutes);

        Livewire::test(CreateBlogPost::class)
            ->fillForm($this->valid(['slug' => ['tr' => 'kisa-yazi'], 'body' => ['tr' => '<p>iki sözcük</p>']]))
            ->call('create');
        $this->assertSame(1, BlogPost::query()->where('slug->tr', 'kisa-yazi')->firstOrFail()->reading_minutes);
    }

    public function test_state_is_draft_scheduled_or_published_from_the_publish_date_and_the_filter_follows(): void
    {
        $draft = BlogPost::factory()->draft()->create();
        $scheduled = BlogPost::factory()->scheduled()->create();
        $published = BlogPost::factory()->create(['published_at' => now()->subDay()]);

        Livewire::test(ListBlogPosts::class)
            ->assertTableColumnFormattedStateSet('state', 'Taslak', $draft)
            ->assertTableColumnFormattedStateSet('state', 'Zamanlandı', $scheduled)
            ->assertTableColumnFormattedStateSet('state', 'Yayında', $published)
            ->filterTable('state', 'draft')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$scheduled, $published])
            ->filterTable('state', 'scheduled')->assertCanSeeTableRecords([$scheduled])->assertCanNotSeeTableRecords([$draft, $published])
            ->filterTable('state', 'published')->assertCanSeeTableRecords([$published])->assertCanNotSeeTableRecords([$draft, $scheduled]);
    }

    public function test_table_has_the_plans_columns_filters_and_actions(): void
    {
        $this->assertListHas(
            ListBlogPosts::class,
            columns: ['title', 'category', 'author', 'state', 'published_at', 'is_featured', 'view_count', 'reading_minutes'],
            filters: ['blog_category_id', 'author_id', 'state', 'is_featured'],
            rowActions: ['view', 'edit', 'storefront', 'duplicate'],
            bulkActions: ['publish', 'draft', 'delete'],
        );
    }

    public function test_open_in_the_shop_is_only_for_published_posts(): void
    {
        $draft = BlogPost::factory()->draft()->create();
        $published = BlogPost::factory()->create(['published_at' => now()->subDay()]);

        Livewire::test(ListBlogPosts::class)
            ->assertTableActionHidden('storefront', $draft)
            ->assertTableActionVisible('storefront', $published);
    }

    public function test_bulk_publish_sets_now_and_bulk_draft_clears_the_date(): void
    {
        $a = BlogPost::factory()->draft()->create();
        $b = BlogPost::factory()->create(['published_at' => now()->subDay()]);

        Livewire::test(ListBlogPosts::class)->selectTableRecords([$a->getKey()])->callAction(TestAction::make('publish')->table()->bulk());
        $this->assertNotNull($a->fresh()->published_at);
        $this->assertTrue($a->fresh()->published_at->lte(now()));

        Livewire::test(ListBlogPosts::class)->selectTableRecords([$b->getKey()])->callAction(TestAction::make('draft')->table()->bulk());
        $this->assertNull($b->fresh()->published_at);
    }
}
