<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\ScentFamilyKey;
use App\Enums\UserRole;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\ScentFamilies\Pages\EditScentFamily;
use App\Filament\Resources\ScentFamilies\ScentFamilyResource;
use App\Filament\Resources\ScentNotes\Pages\EditScentNote;
use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Resources\Scents\Pages\EditScent;
use App\Filament\Resources\Scents\ScentResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class TaxonomyResourcesTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_every_catalog_page_opens_by_its_readable_address(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create(['name' => ['tr' => 'Oda Kokusu', 'en' => 'Room Scent'], 'slug' => ['tr' => 'oda-kokusu', 'en' => 'room-scent']]);
        $family = ScentFamily::factory()->key(ScentFamilyKey::Woody)->create();
        $note = ScentNote::factory()->create(['slug' => ['tr' => 'bergamot', 'en' => 'bergamot']]);
        $scent = Scent::factory()->create(['slug' => ['tr' => 'amber-ve-sedir-kokusu', 'en' => 'amber-and-cedar-scent']]);

        $this->assertStringEndsWith('/admin/categories/oda-kokusu/edit', CategoryResource::getUrl('edit', ['record' => $category]));
        $this->assertStringEndsWith('/admin/scents/'.$family->translate('slug', 'tr').'/edit', ScentFamilyResource::getUrl('edit', ['record' => $family]));

        foreach ([
            [CategoryResource::class, $category],
            [ScentFamilyResource::class, $family],
            [ScentNoteResource::class, $note],
            [ScentResource::class, $scent],
        ] as [$resource, $record]) {
            $this->get($resource::getUrl('index'))->assertOk();
            $this->get($resource::getUrl('create'))->assertOk();
            $this->get($resource::getUrl('view', ['record' => $record]))->assertOk();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
        }

        $this->actingAsCustomer();

        $this->get(CategoryResource::getUrl('index'))->assertForbidden();
        $this->get(ScentResource::getUrl('index'))->assertForbidden();
    }

    public function test_a_category_is_saved_with_its_guide_and_questions_cleaned(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $root = Category::factory()->create();

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => ['tr' => 'Kokulu Mum', 'en' => 'Scented Candle'],
                'slug' => ['tr' => 'soya-mumlari', 'en' => 'soy-candles'],
                'parent_id' => $root->getKey(),
                'shape' => 'jar',
                'tone' => 'wax',
                'guide' => [
                    'tr' => [
                        'title' => 'Mum Rehberi',
                        'intro' => '<p>Giriş <script>alert(1)</script></p>',
                        'sections' => [
                            ['title' => 'İlk Yakış', 'id' => '', 'html' => '<p>Yüzey eriyene kadar yakın.</p>'],
                        ],
                    ],
                ],
                'faq' => ['tr' => [['question' => 'Ne kadar yanar?', 'answer' => '<p>45 saat.</p>']]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::query()->where('slug->tr', 'soya-mumlari')->firstOrFail();
        $guide = $category->getTranslations('guide')['tr'];

        $this->assertSame($root->getKey(), $category->parent_id);
        $this->assertStringNotContainsString('script', $guide['intro']);
        $this->assertCount(1, $guide['sections']);
        $this->assertSame('ilk-yakis', $guide['sections'][0]['id']);
        $this->assertSame('Ne kadar yanar?', $category->getTranslations('faq')['tr'][0]['question']);
        $this->assertArrayNotHasKey('en', $category->getTranslations('guide'), json_encode($category->getTranslations('guide')));
    }

    public function test_categories_stay_one_level_deep_and_are_not_deleted_while_used(): void
    {
        $this->actingAsAdmin();
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $other = Category::factory()->create();
        Product::factory()->withDefaultVariant()->create(['category_id' => $child->getKey()]);

        Livewire::test(EditCategory::class, ['record' => $root->getRouteKey()])
            ->fillForm(['parent_id' => $other->getKey()])
            ->call('save')
            ->assertHasFormErrors(['parent_id']);

        Livewire::test(EditCategory::class, ['record' => $child->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertModelExists($child);
    }

    public function test_a_scent_family_keeps_its_key_and_lists_its_neighbours(): void
    {
        $this->actingAsAdmin();
        $family = ScentFamily::factory()->key(ScentFamilyKey::Woody)->create();

        Livewire::test(EditScentFamily::class, ['record' => 'woody'])
            ->assertFormFieldDisabled('key')
            ->fillForm([
                'name' => ['tr' => 'Odunsu', 'en' => 'Woody'],
                'neighbours' => ['smoky', 'spicy'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['smoky', 'spicy'], $family->refresh()->neighbours);
        $this->assertSame(ScentFamilyKey::Woody, $family->key);
    }

    public function test_a_note_page_is_saved_without_empty_parts(): void
    {
        $this->actingAsAdmin();
        $note = ScentNote::factory()->create();

        Livewire::test(EditScentNote::class, ['record' => $note->getRouteKey()])
            ->fillForm([
                'content' => [
                    'tr' => [
                        'smell' => [['paragraph' => 'Parlak ve ekşimsi.']],
                        'character' => 'Taze',
                        'profile' => ['warmth' => 2, 'sweetness' => null, 'lasting' => 3],
                        'sources' => [['name' => 'Bergamot', 'botanical' => 'Citrus bergamia', 'origin' => 'İtalya', 'smell' => '']],
                        'pairs' => [],
                        'home' => [],
                        'faq' => [['question' => 'Uçucu mudur?', 'answer' => 'Evet, üst notadır.']],
                    ],
                    'en' => [],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $content = $note->refresh()->getTranslations('content');

        $this->assertSame(['tr'], array_keys($content));
        $this->assertSame(['Parlak ve ekşimsi.'], $content['tr']['smell']);
        $this->assertSame(['warmth' => 2, 'lasting' => 3], $content['tr']['profile']);
        $this->assertSame('Uçucu mudur?', $content['tr']['faq'][0]['question']);
        $this->assertArrayNotHasKey('pairs', $content['tr']);
    }

    public function test_a_scent_page_keeps_its_pairings_in_both_languages(): void
    {
        $this->actingAsAdmin();
        $scent = Scent::factory()->create();
        $pair = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'beyaz-ada-cayi', 'en' => 'white-tea']]);

        Livewire::test(EditScent::class, ['record' => $scent->getRouteKey()])
            ->fillForm([
                'pairs' => ['beyaz-ada-cayi'],
                'content' => [
                    'tr' => ['journey_intro' => 'Notalar zamanla açılır.', 'rooms' => [['icon' => 'home', 'title' => 'Salon', 'text' => 'Akşam için.']], 'story' => '<p>Hikâye</p>', 'faq' => []],
                    'en' => ['journey_intro' => 'The notes open in time.', 'rooms' => [], 'story' => null, 'faq' => []],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $content = $scent->refresh()->getTranslations('content');

        $this->assertSame(['beyaz-ada-cayi'], $content['tr']['pairs']);
        $this->assertSame(['beyaz-ada-cayi'], $content['en']['pairs']);
        $this->assertSame('Salon', $content['tr']['rooms'][0]['title']);
        $this->assertNotNull($pair);

        Livewire::test(EditScent::class, ['record' => $scent->getRouteKey()])
            ->assertFormSet(['pairs' => ['beyaz-ada-cayi']]);
    }

    public function test_the_editor_cannot_delete_a_category(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $category = Category::factory()->create();

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->assertActionHidden(TestAction::make(DeleteAction::class));
    }
}
