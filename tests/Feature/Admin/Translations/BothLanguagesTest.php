<?php

namespace Tests\Feature\Admin\Translations;

use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\BlogPost;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Slug;
use App\Models\SlugRedirect;
use App\Support\Localization\Locales;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Admin\Translations\Concerns\FullyTranslatedRecords;
use Tests\Feature\Admin\Translations\Concerns\SnapshotsTranslations;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/**
 * The edit forms of the content resources, on one fully translated record
 * each: an untouched save changes nothing; a change in one language leaves
 * the other as it was; an emptied English text falls back to Turkish; and
 * the English that is stored survives every save made while English is off
 * (Ayarlar › Diller) and is back in the form when it is turned on again.
 */
class BothLanguagesTest extends TestCase
{
    use ActsAsPanelUser, FullyTranslatedRecords, RefreshDatabase, RequestsSlashAddresses, SnapshotsTranslations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
        $this->actingAsAdmin();
    }

    private function english(bool $on): void
    {
        Setting::put('languages', ['en' => ['name' => 'English', 'region' => 'International', 'active' => $on]]);
        Locales::reset();
    }

    public function test_an_untouched_save_of_a_fully_translated_record_changes_nothing(): void
    {
        foreach ($this->fullyTranslatedRecords() as $name => $case) {
            $before = $this->snapshot();

            Livewire::test($this->editPage($case['resource']), ['record' => $case['record']->getRouteKey()])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame([], $this->differences($before, $this->snapshot()), $name);
        }
    }

    public function test_a_change_in_one_language_leaves_the_other_language_untouched(): void
    {
        foreach ($this->fullyTranslatedRecords() as $name => $case) {
            /** @var Model $record */
            $record = $case['record'];
            $text = $case['text'];
            $column = $record->getTable().'#'.$record->getKey().'.'.$text;

            foreach (['en' => 'Only the English text was changed.', 'tr' => 'Yalnız Türkçe metin değişti.'] as $locale => $typed) {
                $before = $this->snapshot();

                Livewire::test($this->editPage($case['resource']), ['record' => $record->refresh()->getRouteKey()])
                    ->set("data.{$text}.{$locale}", $typed)
                    ->call('save')
                    ->assertHasNoFormErrors();

                $changed = $this->differences($before, $this->snapshot());

                $this->assertCount(1, $changed, $name.': '.implode("\n", $changed));
                $this->assertStringStartsWith("{$column} › {$locale}: ", $changed[0], $name);
                $this->assertSame($typed, $record->refresh()->translate($text, $locale, false), $name);
            }
        }
    }

    public function test_an_emptied_english_text_is_removed_and_reads_as_the_turkish_one(): void
    {
        foreach ($this->fullyTranslatedRecords() as $name => $case) {
            /** @var Model $record */
            $record = $case['record'];
            $text = $case['text'];
            $turkish = $record->translate($text, 'tr', false);
            $before = $this->snapshot();

            Livewire::test($this->editPage($case['resource']), ['record' => $record->getRouteKey()])
                ->set("data.{$text}.en", '')
                ->call('save')
                ->assertHasNoFormErrors();

            $changed = $this->differences($before, $this->snapshot());

            $this->assertCount(1, $changed, $name.': '.implode("\n", $changed));
            $this->assertStringEndsWith('→ (none)', $changed[0], $name);
            $this->assertNotSame('', (string) $turkish, $name);
            $this->assertSame($turkish, $record->refresh()->translate($text, 'en'), $name);
        }
    }

    public function test_a_product_whose_english_is_all_emptied_is_served_in_turkish_without_an_orphan_address(): void
    {
        /** @var Product $product */
        $product = $this->fullyTranslatedRecords()['products']['record'];
        $variant = $product->variants()->firstOrFail();

        $test = Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()]);

        foreach ($product->getTranslatableAttributes() as $attribute) {
            $test->set("data.{$attribute}.en", $attribute === 'details' ? [] : '');
        }

        $test->set("data.variants.record-{$variant->getKey()}.name.en", '')
            ->set("data.variants.record-{$variant->getKey()}.burn_time.en", '')
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();

        foreach ($product->getTranslatableAttributes() as $attribute) {
            $this->assertArrayNotHasKey('en', $product->getTranslations($attribute), $attribute);
            $this->assertSame($product->translate($attribute, 'tr'), $product->translate($attribute, 'en'), $attribute);
        }

        $this->assertSame('220 g', $variant->refresh()->translate('name', 'en'));

        /* The English address is gone from the index; the one it had is kept as an old address of the same product. */
        $this->assertSame(['tr' => 'kis-bahcesi'], Slug::query()->where('sluggable_id', $product->getKey())->where('sluggable_type', $product->getMorphClass())->pluck('slug', 'locale')->all());
        $this->assertSame(['en' => 'winter-garden'], SlugRedirect::query()->where('sluggable_id', $product->getKey())->pluck('slug', 'locale')->all());

        $this->get('/en/kis-bahcesi/')->assertOk()->assertSee('Kış Bahçesi')->assertDontSee('Winter Garden');
        $this->get('/en/winter-garden/')->assertStatus(301)->assertRedirect('/en/kis-bahcesi/');
        $this->get('/kis-bahcesi/')->assertOk()->assertSee('Kış Bahçesi');
    }

    public function test_the_stored_english_survives_saves_made_while_english_is_off_and_returns_with_it(): void
    {
        $cases = $this->fullyTranslatedRecords();
        $stored = $this->snapshot();

        $this->english(false);
        $this->assertSame(['tr'], Locales::all());

        foreach ($cases as $name => $case) {
            /** @var Model $record */
            $record = $case['record'];
            $text = $case['text'];
            $english = $record->translate($text, 'en', false);
            $column = $record->getTable().'#'.$record->getKey().'.'.$text;

            /* No English field while the language is off; Turkish is edited, then emptied. */
            foreach (['Kapalıyken yazılan Türkçe metin.', ''] as $typed) {
                $before = $this->snapshot();

                $test = Livewire::test($this->editPage($case['resource']), ['record' => $record->refresh()->getRouteKey()]);
                $fields = $this->fieldPaths($test);

                $this->assertContains("{$text}.tr", $fields, $name);
                $this->assertSame([], array_values(preg_grep('/(^|\.)en(\.|$)/', $fields)), $name);

                $test->set("data.{$text}.tr", $typed)->call('save')->assertHasNoFormErrors();

                $changed = $this->differences($before, $this->snapshot());

                $this->assertCount(1, $changed, $name.': '.implode("\n", $changed));
                $this->assertStringStartsWith("{$column} › tr: ", $changed[0], $name);
                $this->assertSame($english, $record->refresh()->translate($text, 'en', false), $name);
            }
        }

        $this->english(true);
        $this->assertSame(['tr', 'en'], Locales::all());

        foreach ($cases as $name => $case) {
            /** @var Model $record */
            $record = $case['record'];
            $text = $case['text'];

            $test = Livewire::test($this->editPage($case['resource']), ['record' => $record->refresh()->getRouteKey()]);

            $this->assertContains("{$text}.en", $this->fieldPaths($test), $name);

            $test->assertSet("data.{$text}.en", $record->translate($text, 'en', false))
                ->set("data.{$text}.tr", $this->turkishOf($stored, $record, $text))
                ->call('save')
                ->assertHasNoFormErrors();
        }

        /* After the Turkish texts are written back, everything is as it was before English was turned off. */
        $this->assertSame([], $this->differences($stored, $this->snapshot()));
    }

    public function test_an_articles_video_keeps_its_english_title_and_what_the_form_has_no_field_for_while_english_is_off(): void
    {
        /** @var BlogPost $post */
        $post = $this->fullyTranslatedRecords()['blog_posts']['record'];

        $this->english(false);

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->set('data.video.title.tr', 'Fitili Kesmek')
            ->call('save')
            ->assertHasNoFormErrors();

        $video = $post->refresh()->getAttribute('video');

        $this->assertSame(['tr' => 'Fitili Kesmek', 'en' => 'Trimming the Wick'], $video['title']);
        $this->assertSame(['tr' => '<p>Ses yok.</p>', 'en' => '<p>No sound.</p>'], $video['transcript']);
        $this->assertSame(['v-wick', 'tr'], [$video['id'], $video['srclang']]);
    }

    /**
     * The Turkish text of a record in an earlier snapshot.
     *
     * @param  array<string, array<int|string, array<string, mixed>>>  $snapshot
     */
    private function turkishOf(array $snapshot, Model $record, string $attribute): string
    {
        return (string) json_decode((string) $snapshot[$record->getTable()][$record->getKey()][$attribute], true)['tr'];
    }
}
