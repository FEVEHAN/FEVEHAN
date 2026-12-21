<?php

namespace Tests\Feature\Blueprints;

use App\Filament\Resources\Authors\Pages\CreateAuthor;
use App\Filament\Resources\Authors\Pages\EditAuthor;
use App\Filament\Resources\Authors\Pages\ListAuthors;
use App\Models\Author;
use App\Models\BlogPost;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * docs/40-blueprints/authors.md: every clause of the plan, one method each.
 */
class AuthorsBlueprintTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_form_has_every_field_the_plan_lists(): void
    {
        Livewire::test(CreateAuthor::class)
            ->assertFormFieldExists('name.tr')
            ->assertFormFieldExists('name.en')
            ->assertFormFieldExists('slug.tr')
            ->assertFormFieldExists('slug.en')
            ->assertFormFieldExists('role.tr')
            ->assertFormFieldExists('role.en')
            ->assertFormFieldExists('bio.tr')
            ->assertFormFieldExists('bio.en')
            ->fillForm(['members' => ['tr' => [['name' => 'Ada', 'role' => 'Kurucu', 'text' => 'Metin']], 'en' => [['name' => 'Ada', 'role' => 'Founder', 'text' => 'Text']]]])
            ->assertFormSet(fn (array $state): bool => count($state['members']['tr']) === 1 && count($state['members']['en']) === 1)
            ->assertFormFieldExists('avatar')
            ->assertFormFieldExists('sort')
            ->assertFormFieldExists('shape')
            ->assertFormFieldExists('tone')
            ->assertFormFieldExists('seo_title.tr')
            ->assertFormFieldExists('seo_description.en');
    }

    public function test_turkish_name_is_required_and_capped_at_eighty_characters(): void
    {
        Livewire::test(CreateAuthor::class)
            ->fillForm(['name' => ['tr' => '', 'en' => ''], 'slug' => ['tr' => 'x', 'en' => '']])
            ->call('create')
            ->assertHasFormErrors(['name.tr' => 'required']);

        Livewire::test(CreateAuthor::class)
            ->fillForm(['name' => ['tr' => str_repeat('a', 81)], 'slug' => ['tr' => 'uzun']])
            ->call('create')
            ->assertHasFormErrors(['name.tr' => 'max']);
    }

    public function test_table_lists_the_author_with_post_count_and_the_filter_the_plan_names(): void
    {
        $author = Author::factory()->create();
        BlogPost::factory()->count(2)->create(['author_id' => $author->getKey()]);
        $empty = Author::factory()->create();

        Livewire::test(ListAuthors::class)
            ->assertTableColumnExists('name')
            ->assertTableColumnExists('posts_count')
            ->assertTableColumnStateSet('posts_count', 2, $author)
            ->assertCanSeeTableRecords([$author, $empty])
            ->filterTable('has_posts')
            ->assertCanSeeTableRecords([$author])
            ->assertCanNotSeeTableRecords([$empty]);
    }

    public function test_row_actions_are_view_edit_and_open_in_the_shop_and_delete_lives_on_the_edit_page(): void
    {
        $author = Author::factory()->create();

        Livewire::test(ListAuthors::class)
            ->assertTableActionExists('view')
            ->assertTableActionExists('edit')
            ->assertTableActionExists('storefront');

        Livewire::test(EditAuthor::class, ['record' => $author->getRouteKey()])
            ->assertActionExists(DeleteAction::class);
    }

    public function test_an_author_with_posts_cannot_be_deleted_and_one_without_can(): void
    {
        $author = Author::factory()->create();
        BlogPost::factory()->create(['author_id' => $author->getKey()]);
        $free = Author::factory()->create();

        Livewire::test(EditAuthor::class, ['record' => $author->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertModelExists($author);

        Livewire::test(EditAuthor::class, ['record' => $free->getRouteKey()])->callAction(DeleteAction::class);
        $this->assertSoftDeleted($free);
    }
}
