<?php

namespace Tests\Feature\Admin;

use App\Domain\Content\LanguagePack;
use App\Filament\Pages\SettingsLanguages;
use App\Models\Category;
use App\Models\Page;
use App\Models\Setting;
use App\Models\Slug;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * The ready translations of the stored content (App\Domain\Content\LanguagePack):
 * a pack knows a text by its Turkish and fills only what is empty.
 */
class LanguagePackTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('framework/testing/language-packs-'.uniqid());
        File::ensureDirectoryExists($this->folder);
        config(['shop.language_packs' => $this->folder]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    /** @param  array<string, array<string, mixed>>  $entries  "table.column" => Turkish value => translation */
    private function pack(string $code, array $entries): void
    {
        $keyed = [];

        foreach ($entries as $entry => $lines) {
            foreach ($lines as $line) {
                $keyed[$entry][LanguagePack::fingerprint($line[0])] = $line[1];
            }
        }

        File::put($this->folder.'/'.$code.'.json', json_encode(['language' => $code, 'entries' => $keyed], JSON_UNESCAPED_UNICODE));
    }

    private function category(): Category
    {
        return Category::factory()->create([
            'name' => ['tr' => 'Mum', 'en' => 'Candles'],
            'slug' => ['tr' => 'mum', 'en' => 'candles'],
            'lead' => ['tr' => 'Pamuk fitil, geri dönüştürülebilir cam.', 'en' => 'Cotton wick, recyclable glass.'],
        ]);
    }

    public function test_the_empty_fields_of_the_language_are_filled_and_the_address_answers(): void
    {
        $category = $this->category();
        $saved = $category->fresh()->updated_at;
        $this->pack('de', [
            'categories.name' => [['Mum', 'Kerzen']],
            'categories.slug' => [['mum', 'kerzen']],
            'categories.lead' => [['Pamuk  fitil,  geri dönüştürülebilir cam.', 'Baumwolldocht, recycelbares Glas.']],
        ]);

        $this->travel(1)->days();
        $result = LanguagePack::import('de');

        $category->refresh();
        $this->assertSame(['filled' => 3, 'kept' => 0, 'unknown' => 0, 'failed' => []], $result);
        $this->assertSame('Kerzen', $category->translate('name', 'de', false));
        $this->assertSame('Baumwolldocht, recycelbares Glas.', $category->translate('lead', 'de', false));
        $this->assertSame('Candles', $category->translate('name', 'en', false));
        $this->assertTrue($saved->equalTo($category->updated_at));
        $this->assertTrue(Slug::query()->where('locale', 'de')->where('slug', 'kerzen')->whereMorphedTo('sluggable', $category)->exists());
    }

    public function test_what_is_already_written_stays_and_an_unknown_turkish_text_is_left_for_the_panel(): void
    {
        $category = $this->category();
        $category->setTranslation('name', 'de', 'Kerzen aus dem Atelier')->save();
        $this->pack('de', [
            'categories.name' => [['Mum', 'Kerzen']],
            'categories.lead' => [['Başka bir giriş cümlesi.', 'Ein anderer Einleitungssatz.']],
        ]);

        $result = LanguagePack::import('de');

        $category->refresh();
        $this->assertSame(['filled' => 0, 'kept' => 1, 'unknown' => 1, 'failed' => []], $result);
        $this->assertSame('Kerzen aus dem Atelier', $category->translate('name', 'de', false));
        $this->assertNull($category->translate('lead', 'de', false));
    }

    public function test_an_address_another_record_holds_is_left_out_and_the_texts_are_still_written(): void
    {
        Category::factory()->create(['name' => ['tr' => 'Tütsü', 'en' => 'Incense'], 'slug' => ['tr' => 'tutsu', 'en' => 'kerzen']]);
        $category = $this->category();
        $this->pack('de', ['categories.name' => [['Mum', 'Kerzen']], 'categories.slug' => [['mum', 'kerzen']]]);

        $result = LanguagePack::import('de');

        $category->refresh();
        $this->assertSame(1, $result['filled']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame('Kerzen', $category->translate('name', 'de', false));
        $this->assertNull($category->translate('slug', 'de', false));
    }

    public function test_texts_kept_in_depth_are_filled_in_pages_and_settings(): void
    {
        $page = Page::factory()->create([
            'updated_label' => ['tr' => '24 Aralık 2026', 'en' => '24 December 2026'],
            'history' => [['version' => '1.0', 'date' => ['tr' => '24 Aralık 2026', 'en' => '24 December 2026'], 'note' => ['tr' => 'İlk yayın', 'en' => 'First release']]],
        ]);
        Setting::put('season', ['name' => ['tr' => 'Kış Şenliği', 'en' => 'Winter Fair'], 'day' => '12-31']);
        Setting::put('demo', ['label' => ['tr' => 'Yılbaşı', 'en' => 'New Year']]);
        $this->pack('de', [
            'pages.updated_label' => [['24 Aralık 2026', '24. Dezember 2026']],
            'pages.history' => [['24 Aralık 2026', '24. Dezember 2026'], ['İlk yayın', 'Erstveröffentlichung']],
            'settings' => [['Kış Şenliği', 'Winterfest']],
        ]);

        LanguagePack::import('de');

        $page->refresh();
        $this->assertSame('24. Dezember 2026', $page->translate('updated_label', 'de', false));
        $this->assertSame('24. Dezember 2026', $page->history[0]['date']['de']);
        $this->assertSame('Erstveröffentlichung', $page->history[0]['note']['de']);
        $this->assertSame('1.0', $page->history[0]['version']);
        $this->assertSame('Winterfest', Setting::get('season')['name']['de']);
        $this->assertSame('12-31', Setting::get('season')['day']);
        /* A setting whose Turkish text is a sentence of the interface takes that sentence's line. */
        $this->assertSame(__('Yılbaşı', [], 'de'), Setting::get('demo')['label']['de']);
        $this->assertNotSame('Yılbaşı', Setting::get('demo')['label']['de']);
        $this->assertSame(['tr', 'en', 'de', 'nl', 'fr'], array_keys(Locales::registry()));
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $category = $this->category();
        $this->pack('de', ['categories.name' => [['Mum', 'Kerzen']]]);

        $this->artisan('languages:import', ['code' => ['de'], '--dry-run' => true])
            ->expectsOutputToContain('de: 1 alan yazılacak')
            ->assertSuccessful();

        $this->assertNull($category->fresh()->translate('name', 'de', false));

        $this->artisan('languages:import', ['code' => ['xx']])->assertFailed();
    }

    public function test_the_languages_page_loads_the_packs_of_the_chosen_languages(): void
    {
        $this->actingAsAdmin();
        $category = $this->category();

        Livewire::test(SettingsLanguages::class)->assertActionHidden('importPacks');

        $this->pack('de', ['categories.name' => [['Mum', 'Kerzen']]]);
        $this->pack('fr', ['categories.name' => [['Mum', 'Bougies']]]);

        Livewire::test(SettingsLanguages::class)
            ->assertActionVisible('importPacks')
            ->callAction('importPacks', ['codes' => ['de']])
            ->assertHasNoActionErrors()
            ->assertNotified('Hazır Çeviriler Yüklendi');

        $category->refresh();
        $this->assertSame('Kerzen', $category->translate('name', 'de', false));
        $this->assertNull($category->translate('name', 'fr', false));
    }

    /** @return array<string, array{0: string}> */
    public static function shippedLanguages(): array
    {
        return ['de' => ['de'], 'nl' => ['nl'], 'fr' => ['fr']];
    }

    #[DataProvider('shippedLanguages')]
    public function test_the_pack_the_shop_ships_is_sound(string $code): void
    {
        config(['shop.language_packs' => null]);

        $this->assertTrue(LanguagePack::exists($code));

        $pack = json_decode(File::get(LanguagePack::path($code)), true);

        $this->assertSame($code, $pack['language']);
        $this->assertNotEmpty($pack['entries']);

        foreach ($pack['entries'] as $entry => $lines) {
            foreach ($lines as $fingerprint => $translation) {
                $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) $fingerprint);
                $this->assertNotEmpty($translation, $entry);

                if (str_ends_with($entry, '.slug')) {
                    $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $translation);
                }
            }
        }
    }
}
