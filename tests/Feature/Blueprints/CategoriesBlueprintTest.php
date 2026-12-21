<?php

namespace Tests\Feature\Blueprints;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/categories.md */
class CategoriesBlueprintTest extends TestCase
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
        return array_replace_recursive(['name' => ['tr' => 'Yeni Kategori'], 'slug' => ['tr' => 'yeni-kategori']], $override);
    }

    public function test_form_has_every_field_the_plan_lists(): void
    {
        $this->assertFormHasFields(CreateCategory::class, [
            'parent_id', 'name.tr', 'name.en', 'slug.tr', 'slug.en', 'lead.tr', 'lead.en', 'description.tr', 'description.en',
            'sort', 'is_active', 'shape', 'tone',
            'guide.tr.title', 'guide.tr.intro', 'guide.tr.sections', 'guide.en.title', 'guide.en.intro', 'guide.en.sections',
            'faq.tr', 'faq.en', 'seo_title.tr', 'seo_title.en', 'seo_description.tr', 'seo_description.en',
        ]);
    }

    public function test_name_is_required_and_capped_and_sort_is_not_negative(): void
    {
        Livewire::test(CreateCategory::class)->fillForm($this->valid(['name' => ['tr' => '']]))->call('create')->assertHasFormErrors(['name.tr' => 'required']);
        Livewire::test(CreateCategory::class)->fillForm($this->valid(['name' => ['tr' => str_repeat('a', 81)]]))->call('create')->assertHasFormErrors(['name.tr' => 'max']);
        Livewire::test(CreateCategory::class)->fillForm($this->valid(['sort' => -1]))->call('create')->assertHasFormErrors(['sort']);
    }

    public function test_the_parent_list_holds_only_root_categories_and_a_category_cannot_be_its_own_parent_or_move_under_another_while_it_has_children(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $other = Category::factory()->create();

        $create = $this->formField(Livewire::test(CreateCategory::class), 'parent_id')->getOptions();
        $this->assertArrayHasKey($other->getKey(), $create);
        $this->assertArrayNotHasKey($child->getKey(), $create);

        $edit = $this->formField(Livewire::test(EditCategory::class, ['record' => $root->getRouteKey()]), 'parent_id')->getOptions();
        $this->assertArrayNotHasKey($root->getKey(), $edit);
        $this->assertArrayNotHasKey($child->getKey(), $edit);

        Livewire::test(EditCategory::class, ['record' => $root->getRouteKey()])->fillForm(['parent_id' => $root->getKey()])->call('save')->assertHasFormErrors(['parent_id']);
        Livewire::test(EditCategory::class, ['record' => $root->getRouteKey()])->fillForm(['parent_id' => $other->getKey()])->call('save')->assertHasFormErrors(['parent_id']);
    }

    public function test_a_guide_section_needs_a_title_and_a_question_needs_its_answer(): void
    {
        Livewire::test(CreateCategory::class)
            ->fillForm($this->valid(['guide' => ['tr' => ['title' => 'Rehber', 'intro' => '', 'sections' => [['title' => '', 'html' => '<p>x</p>']]]]]))
            ->call('create')
            ->assertHasFormErrors();

        Livewire::test(CreateCategory::class)
            ->fillForm($this->valid(['faq' => ['tr' => [['question' => 'Soru?', 'answer' => '']]]]))
            ->call('create')
            ->assertHasFormErrors();
    }

    public function test_rich_text_is_cleaned_on_save(): void
    {
        Livewire::test(CreateCategory::class)
            ->fillForm($this->valid(['guide' => ['tr' => ['title' => 'Rehber', 'intro' => '<p>Giriş</p><script>alert(1)</script>', 'sections' => []]]]))
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::query()->where('slug->tr', 'yeni-kategori')->firstOrFail();
        $this->assertStringNotContainsString('<script', json_encode($category->getTranslations('guide')));
    }

    public function test_table_has_the_plans_columns_filters_and_actions(): void
    {
        $this->assertListHas(
            ListCategories::class,
            columns: ['name', 'products_count', 'children_count', 'is_active', 'sort', 'updated_at'],
            filters: ['is_active', 'level'],
            rowActions: ['view', 'edit', 'storefront'],
            bulkActions: ['activate', 'deactivate', 'delete'],
        );
    }

    public function test_the_level_filter_splits_roots_from_children_and_product_count_is_shown(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        Product::factory()->withDefaultVariant()->count(2)->create(['category_id' => $child->getKey()]);

        Livewire::test(ListCategories::class)
            ->assertTableColumnStateSet('products_count', 2, $child)
            ->filterTable('level', 'root')->assertCanSeeTableRecords([$root])->assertCanNotSeeTableRecords([$child])
            ->filterTable('level', 'child')->assertCanSeeTableRecords([$child])->assertCanNotSeeTableRecords([$root]);
    }

    public function test_bulk_show_and_hide_flip_visibility(): void
    {
        $category = Category::factory()->create(['is_active' => false]);

        Livewire::test(ListCategories::class)->selectTableRecords([$category->getKey()])->callAction(TestAction::make('activate')->table()->bulk());
        $this->assertTrue($category->fresh()->is_active);

        Livewire::test(ListCategories::class)->selectTableRecords([$category->getKey()])->callAction(TestAction::make('deactivate')->table()->bulk());
        $this->assertFalse($category->fresh()->is_active);
    }

    public function test_a_category_with_products_is_not_deleted_and_an_empty_one_is(): void
    {
        $used = Category::factory()->create();
        Product::factory()->withDefaultVariant()->create(['category_id' => $used->getKey()]);
        $empty = Category::factory()->create();

        Livewire::test(EditCategory::class, ['record' => $used->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelExists($used);
        $this->assertNull($used->fresh()->deleted_at ?? null);

        Livewire::test(EditCategory::class, ['record' => $empty->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertTrue(Category::withTrashed()->find($empty->getKey())?->trashed() ?? ! Category::query()->whereKey($empty->getKey())->exists());
    }
}
