<?php

namespace Tests\Feature\Admin\Translations;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Admin\Translations\Concerns\FullyTranslatedRecords;
use Tests\TestCase;

/**
 * "Does the panel have a field for it?": every translatable value of every
 * content record, down to the nested leaves, has a field in the record's
 * edit form where its English is typed, and the create forms ask for the
 * same languages as the edit forms.
 */
class EnglishFieldsTest extends TestCase
{
    use ActsAsPanelUser, FullyTranslatedRecords, RefreshDatabase;

    /** Leaves written by the form itself, not typed. */
    private const COMPUTED = [
        'details.en.notes.*.label',
        /* Typed together in guide.en.text, the guide's one editor. */
        'guide.en.intro',
        'guide.en.sections.*.id',
        'guide.en.sections.*.title',
        'guide.en.sections.*.html',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    public function test_every_stored_english_value_has_a_field_in_the_edit_form(): void
    {
        $missing = [];
        $checked = 0;

        foreach ($this->fullyTranslatedRecords() as $name => $case) {
            /** @var Model $record */
            $record = $case['record'];
            $fields = $this->fieldPaths(Livewire::test($this->editPage($case['resource']), ['record' => $record->getRouteKey()]));

            foreach ($this->englishLeaves($record) as $leaf) {
                $checked++;

                if (! in_array($leaf, self::COMPUTED, true) && ! $this->covered($leaf, $fields)) {
                    $missing[] = "{$name}: {$leaf}";
                }
            }
        }

        $this->assertGreaterThan(100, $checked);
        $this->assertSame([], $missing, implode("\n", $missing));
    }

    public function test_every_translatable_column_has_an_english_field_whatever_the_record_holds(): void
    {
        $missing = [];

        foreach ($this->fullyTranslatedRecords() as $name => $case) {
            /** @var Model $record */
            $record = $case['record'];

            if (str_contains($name, 'service')) {
                // A service page's form asks for its own texts only (title, description, lead, sections, extra text).
                continue;
            }

            $fields = $this->fieldPaths(Livewire::test($this->editPage($case['resource']), ['record' => $record->getRouteKey()]));

            foreach ($record->getTranslatableAttributes() as $attribute) {
                foreach (['tr', 'en'] as $locale) {
                    if (! $this->covered("{$attribute}.{$locale}", $fields)) {
                        $missing[] = "{$name}: {$attribute}.{$locale}";
                    }
                }
            }
        }

        $this->assertSame([], $missing, implode("\n", $missing));
    }

    public function test_the_size_and_picture_rows_of_a_product_ask_for_english_too(): void
    {
        $product = Product::factory()->withDefaultVariant()->create();
        $product->images()->create(['path' => 'products/kis-bahcesi-1.jpg', 'alt' => ['tr' => 'Masada mum', 'en' => 'A candle on a table'], 'sort' => 0]);

        $fields = $this->fieldPaths(Livewire::test($this->editPage(ProductResource::class), ['record' => $product->getRouteKey()]));

        foreach (['variants.*.name.en', 'variants.*.burn_time.en', 'images.*.alt.en', 'images.*.alt.tr'] as $path) {
            $this->assertContains($path, $fields);
        }
    }

    public function test_a_new_record_is_asked_for_the_same_english_fields_as_an_existing_one(): void
    {
        foreach ($this->fullyTranslatedRecords() as $name => $case) {
            $create = ($case['resource']::getPages()['create'] ?? null)?->getPage();

            if ($create === null) {
                continue;
            }

            $english = fn (array $paths): array => array_values(array_filter($paths, fn (string $path): bool => preg_match('/(^|\.)en(\.|$)/', $path) === 1 && ! str_contains($path, '*')));

            $onCreate = $english($this->fieldPaths(Livewire::test($create)));
            $onEdit = $english($this->fieldPaths(Livewire::test($this->editPage($case['resource']), ['record' => $case['record']->getRouteKey()])));

            sort($onCreate);
            sort($onEdit);

            $this->assertNotSame([], $onCreate, $name);
            $this->assertSame([], array_values(array_diff($onEdit, $onCreate, $this->onlyOnEdit($name))), $name);
        }
    }

    public function test_the_steps_of_a_new_product_carry_the_english_fields(): void
    {
        $fields = $this->fieldPaths(Livewire::test(CreateProduct::class));

        foreach (['name.en', 'slug.en', 'kind_name.en', 'notes_summary.en', 'summary.en', 'description.en', 'details.en.specs', 'details.en.warning', 'details.en.restock', 'burn_time.en', 'seo_title.en', 'seo_description.en'] as $path) {
            $this->assertContains($path, $fields);
        }
    }

    /** Fields an edit form has and its create form has not, by design. @return list<string> */
    private function onlyOnEdit(string $name): array
    {
        return match ($name) {
            // The change note appears when the version of an existing page is changed.
            'pages' => ['change_note.en'],
            default => [],
        };
    }

    /**
     * The English leaves a record holds: "name.en", "details.en.specs.*.label".
     *
     * @return list<string>
     */
    private function englishLeaves(Model $record): array
    {
        $leaves = [];

        foreach ($record->getTranslatableAttributes() as $attribute) {
            $english = $record->getTranslations($attribute)['en'] ?? null;

            if (blank($english)) {
                continue;
            }

            foreach (is_array($english) ? array_keys(Arr::dot($english)) : [null] as $leaf) {
                $leaves[] = self::starred($attribute.'.en'.($leaf === null ? '' : '.'.$leaf));
            }
        }

        /* Translated texts inside columns that are not translatable as a whole. */
        foreach (['video' => ['title', 'transcript'], 'sections' => null] as $attribute => $parts) {
            $value = $record->getAttributes()[$attribute] ?? null;
            $value = is_string($value) ? json_decode($value, true) : null;

            foreach (array_keys(Arr::dot((array) $value)) as $leaf) {
                if (preg_match('/(^|\.)en$/', (string) $leaf) === 1 && ($parts === null || in_array(explode('.', (string) $leaf)[0], $parts, true))) {
                    $leaves[] = self::starred($attribute.'.'.$leaf);
                }
            }
        }

        return array_values(array_unique($leaves));
    }

    /**
     * A leaf is typed in a field when a field sits at it, above it (a
     * multiple select, a simple repeater) or below it.
     *
     * @param  list<string>  $fields
     */
    private function covered(string $leaf, array $fields): bool
    {
        foreach ($fields as $field) {
            if ($field === $leaf || str_starts_with($field, $leaf.'.') || str_starts_with($leaf, $field.'.')) {
                return true;
            }
        }

        return false;
    }
}
