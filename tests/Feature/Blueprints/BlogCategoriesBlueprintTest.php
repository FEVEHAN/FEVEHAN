<?php

namespace Tests\Feature\Blueprints;

use App\Filament\Resources\BlogCategories\Pages\CreateBlogCategory;
use App\Filament\Resources\BlogCategories\Pages\EditBlogCategory;
use App\Filament\Resources\BlogCategories\Pages\ListBlogCategories;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/blog-categories.md */
class BlogCategoriesBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_form_has_every_field_the_plan_lists(): void
    {
        $this->assertFormHasFields(CreateBlogCategory::class, [
            'name.tr', 'name.en', 'slug.tr', 'slug.en', 'description.tr', 'description.en', 'icon', 'sort',
            'seo_title.tr', 'seo_title.en', 'seo_description.tr', 'seo_description.en',
        ]);
    }

    public function test_name_is_required_in_turkish_up_to_sixty_and_description_up_to_three_hundred(): void
    {
        Livewire::test(CreateBlogCategory::class)
            ->fillForm(['name' => ['tr' => ''], 'slug' => ['tr' => 'konu']])
            ->call('create')
            ->assertHasFormErrors(['name.tr' => 'required']);

        Livewire::test(CreateBlogCategory::class)
            ->fillForm(['name' => ['tr' => str_repeat('a', 61)], 'slug' => ['tr' => 'konu']])
            ->call('create')
            ->assertHasFormErrors(['name.tr' => 'max']);

        Livewire::test(CreateBlogCategory::class)
            ->fillForm(['name' => ['tr' => 'Bakım'], 'slug' => ['tr' => 'bakim-konusu'], 'description' => ['tr' => str_repeat('a', 301)]])
            ->call('create')
            ->assertHasFormErrors(['description.tr' => 'max']);
    }

    public function test_table_has_the_plans_columns_filter_and_actions(): void
    {
        $this->assertListHas(
            ListBlogCategories::class,
            columns: ['name', 'icon', 'posts_count'],
            filters: ['has_posts'],
            rowActions: ['view', 'edit', 'storefront'],
            bulkActions: ['delete'],
        );
    }

    public function test_posts_count_is_shown_and_the_filter_keeps_categories_with_posts(): void
    {
        $with = BlogCategory::factory()->create();
        BlogPost::factory()->count(3)->create(['blog_category_id' => $with->getKey()]);
        $without = BlogCategory::factory()->create();

        Livewire::test(ListBlogCategories::class)
            ->assertTableColumnStateSet('posts_count', 3, $with)
            ->filterTable('has_posts')
            ->assertCanSeeTableRecords([$with])
            ->assertCanNotSeeTableRecords([$without]);
    }

    public function test_a_category_with_posts_is_not_deleted_and_an_empty_one_is(): void
    {
        $with = BlogCategory::factory()->create();
        BlogPost::factory()->create(['blog_category_id' => $with->getKey()]);
        $empty = BlogCategory::factory()->create();

        Livewire::test(EditBlogCategory::class, ['record' => $with->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelExists($with);

        Livewire::test(EditBlogCategory::class, ['record' => $empty->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelMissing($empty);
    }
}
