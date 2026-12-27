<?php

namespace Tests\Feature\Admin;

use App\Domain\Settings\ShopSettings;
use App\Filament\Pages\SettingsBrand;
use App\Filament\Pages\SettingsLanguages;
use App\Filament\Pages\SettingsTranslations;
use App\Models\Setting;
use App\Models\TextOverride;
use App\Support\Format;
use App\Support\Localization\Locales;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class LanguagesTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
    }

    private function switch(string $code, bool $on): void
    {
        $rows = collect(Locales::registry())
            ->map(fn (array $language, string $key): array => ['code' => $key, ...$language, 'active' => $key === $code ? $on : $language['active']])
            ->values()
            ->all();

        Livewire::test(SettingsLanguages::class)->fillForm(['languages' => $rows])->call('save')->assertHasNoFormErrors();
    }

    public function test_the_page_lists_turkish_and_english_and_turkish_cannot_be_turned_off(): void
    {
        $this->assertSame(['tr', 'en'], Locales::all());

        $rows = collect(Locales::registry())->map(fn (array $language, string $key): array => ['code' => $key, ...$language, 'active' => false])->values()->all();
        Livewire::test(SettingsLanguages::class)->fillForm(['languages' => $rows])->call('save');

        $this->assertSame(['tr'], Locales::all());
    }

    public function test_a_language_that_is_off_leaves_no_trace_and_comes_back_when_turned_on(): void
    {
        $this->get('/en/')->assertOk();
        $this->get('/en/sitemap.xml')->assertOk();
        $this->assertStringContainsString('hreflang="en"', $this->get('/')->getContent());

        $this->switch('en', false);

        $this->assertSame(['tr'], Locales::all());
        $this->get('/en/')->assertNotFound();
        $this->get('/en/sitemap-pages.xml')->assertNotFound();
        $this->get('/en/sitemap-products.xml')->assertNotFound();
        $this->get('/en/sitemap.xml')->assertNotFound();

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('hreflang="en"', $home);
        $this->assertStringNotContainsString('/en/', $this->get('/sitemap.xml')->getContent());
        $this->assertStringNotContainsString('/en/', $this->get('/robots.txt')->getContent());
        $this->assertStringNotContainsString('English', $this->get('/llms.txt')->getContent());

        Setting::put('languages', ['en' => ['name' => 'English', 'region' => 'International', 'active' => true]]);

        $this->get('/en/')->assertOk();
        $this->assertStringContainsString('hreflang="en"', $this->get('/')->getContent());
    }

    public function test_a_new_language_is_registered_with_its_own_name_and_stays_off_until_turned_on(): void
    {
        $rows = collect(Locales::registry())->map(fn (array $language, string $key): array => ['code' => $key, ...$language])->values()->all();
        $rows[] = ['code' => 'es', 'name' => 'Español', 'region' => 'España', 'active' => false];

        Livewire::test(SettingsLanguages::class)->fillForm(['languages' => $rows])->call('save')->assertHasNoFormErrors();

        $this->assertContains('es', Locales::known());
        $this->assertNotContains('es', Locales::all());
        $this->assertSame('Español', Locales::name('es'));
        $this->assertSame('es/', Locales::prefix('es'));
    }

    public function test_a_bad_language_code_is_refused(): void
    {
        $rows = collect(Locales::registry())->map(fn (array $language, string $key): array => ['code' => $key, ...$language])->values()->all();
        $rows[] = ['code' => 'DEU1', 'name' => 'Deutsch', 'region' => '', 'active' => true];

        Livewire::test(SettingsLanguages::class)->fillForm(['languages' => $rows])->call('save')->assertHasFormErrors();
    }

    public function test_format_speaks_any_language(): void
    {
        $this->assertSame('1.234,56 TL', str_replace("\u{00A0}", ' ', Format::money(123456, true, 'tr')));
        $this->assertSame('17 Aralık 2026', Format::date('2026-12-17', 'long', 'tr'));
        $this->assertSame('17. Dezember 2026', Format::date('2026-12-17', 'long', 'de'));
        $this->assertSame('17 décembre 2026', Format::date('2026-12-17', 'long', 'fr'));
        $this->assertSame('17 de diciembre de 2026', Format::date('2026-12-17', 'long', 'es'));
        $this->assertSame('Januar', Format::months('de')[1]);
        $this->assertSame('Montag', Format::days('de')[1]);
    }

    public function test_a_window_of_days_is_written_in_the_languages_own_form(): void
    {
        $from = CarbonImmutable::parse('2026-12-29');
        $to = CarbonImmutable::parse('2026-12-30');

        $this->assertSame('29–30 Aralık', Format::dayRange($from, $to, 'tr'));
        $this->assertSame('29–30 December', Format::dayRange($from, $to, 'en'));
        $this->assertSame('29.–30. Dezember', Format::dayRange($from, $to, 'de'), 'German puts its mark after both days.');
        $this->assertSame('29–30 december', Format::dayRange($from, $to, 'nl'));
        $this->assertSame('29–30 décembre', Format::dayRange($from, $to, 'fr'));
        $this->assertSame('29 de diciembre', Format::dayRange($from, $from, 'es'), 'One day is no window.');

        /* Across two months each end is written whole; a letter puts spaces around the dash. */
        $january = CarbonImmutable::parse('2027-01-02');
        $this->assertSame('30 Aralık–2 Ocak', Format::dayRange($to, $january, 'tr'));
        $this->assertSame('30. Dezember–2. Januar', Format::dayRange($to, $january, 'de'));
        $this->assertSame('30 décembre – 2 janvier', Format::dayRange($to, $january, 'fr', ' – '));
    }

    public function test_french_writes_the_first_of_a_month_as_an_ordinal(): void
    {
        $first = CarbonImmutable::parse('2027-01-01');

        $this->assertSame('1er janvier', Format::date($first, 'day', 'fr'));
        $this->assertSame('1er janvier 2027', Format::date($first, 'long', 'fr'));
        $this->assertSame('vendredi 1er janvier', Format::date($first, 'weekday', 'fr'));
        $this->assertSame('1er–2 janvier', Format::dayRange($first, $first->addDay(), 'fr'));
        $this->assertSame('31 décembre–1er janvier', Format::dayRange($first->subDay(), $first, 'fr'));

        /* Only the first: the eleventh, the twenty-first and the thirty-first stay plain numbers, and so does every other language. */
        $this->assertSame('11 janvier', Format::date('2027-01-11', 'day', 'fr'));
        $this->assertSame('21 janvier 2027', Format::date('2027-01-21', 'long', 'fr'));
        $this->assertSame('31 janvier', Format::date('2027-01-31', 'day', 'fr'));
        $this->assertSame('1 januari', Format::date($first, 'day', 'nl'));
        $this->assertSame('1. Januar', Format::date($first, 'day', 'de'));
        $this->assertSame('01/01/2027', Format::date($first, 'short', 'fr'));
    }

    public function test_a_currency_that_is_off_is_gone_from_the_shop_and_lira_cannot_be_turned_off(): void
    {
        Livewire::test(SettingsBrand::class)
            ->fillForm([
                'identity' => ['brand' => 'FEVEHAN', 'logo' => ['width' => null, 'height' => null]],
                'regional' => [
                    'currencies' => [
                        ['code' => 'TRY', 'label' => 'TL · ₺', 'name' => 'Türk lirası', 'active' => false],
                        ['code' => 'USD', 'label' => 'USD · $', 'name' => 'ABD doları', 'active' => false],
                        ['code' => 'EUR', 'label' => 'EUR · €', 'name' => 'Euro', 'rate' => 55.03, 'active' => true],
                    ],
                    'phone_countries' => [['country' => 'TR', 'dial' => '+90']],
                    'phone_countries_more' => [],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        ShopSettings::forget();
        ShopSettings::apply();

        $this->assertSame(['TRY', 'EUR'], array_keys(config('shop.currencies')));
        $this->assertSame(['TRY', 'USD', 'EUR'], array_keys(ShopSettings::allCurrencies()));

        $dialog = $this->get('/')->getContent();
        $this->assertStringContainsString('value="EUR"', $dialog);
        $this->assertStringNotContainsString('value="USD"', $dialog);

        $this->post('/para-birimi', ['currency' => 'USD'])->assertSessionHasErrors('currency');

        $this->assertNotNull(Setting::get('regional'));
    }

    public function test_translations_are_listed_per_language_and_saved_over_the_language_file(): void
    {
        $source = 'Sepet toplamı';
        $hash = sha1($source);

        Livewire::test(SettingsTranslations::class)
            /* English is complete, so the list opens on every sentence, not on an empty "untranslated" filter. */
            ->assertFormSet(['language' => 'en', 'show' => 'all'])
            ->fillForm(['language' => 'en', 'show' => 'all', 'search' => $source, 'page' => 1])
            ->assertFormFieldExists('t.'.$hash)
            ->fillForm(['t' => [$hash => 'Shopping Cart']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Shopping Cart', TextOverride::query()->where('locale', 'en')->where('source_hash', $hash)->value('value'));
    }

    public function test_the_language_and_currency_window_is_gone_when_there_is_nothing_to_choose(): void
    {
        $this->assertStringContainsString('id="locale"', $this->get('/')->getContent());

        Setting::put('languages', ['en' => ['name' => 'English', 'region' => 'International', 'active' => false]]);
        Setting::put('regional', ['currencies' => ['TRY' => ['label' => 'TL · ₺', 'name' => 'Türk lirası']]]);
        ShopSettings::forget();
        ShopSettings::apply();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="locale"', $html);
        $this->assertStringNotContainsString('commandfor="locale"', $html);
    }

    public function test_a_language_that_is_on_has_its_manifest_and_an_unknown_one_has_none(): void
    {
        $manifest = $this->get('/manifest.en.webmanifest')->assertOk();

        $this->assertStringContainsString('"lang": "en"', $manifest->getContent());
        $this->get('/manifest.de.webmanifest')->assertNotFound();
        $this->get('/manifest.es.webmanifest')->assertNotFound();
    }
}
