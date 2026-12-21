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
        $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('hreflang="en"', $this->get('/')->getContent());

        $this->switch('en', false);

        $this->assertSame(['tr'], Locales::all());
        $this->get('/en/')->assertNotFound();
        $this->get('/en/sitemap-pages.xml')->assertNotFound();
        $this->get('/en/sitemap-products.xml')->assertNotFound();
        $this->get('/sitemap-en.xml')->assertNotFound();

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
        $rows[] = ['code' => 'de', 'name' => 'Deutsch', 'region' => 'Deutschland', 'active' => false];

        Livewire::test(SettingsLanguages::class)->fillForm(['languages' => $rows])->call('save')->assertHasNoFormErrors();

        $this->assertContains('de', Locales::known());
        $this->assertNotContains('de', Locales::all());
        $this->assertSame('Deutsch', Locales::name('de'));
        $this->assertSame('de/', Locales::prefix('de'));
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
        $this->assertSame('17 Dezember 2026', Format::date('2026-12-17', 'long', 'de'));
        $this->assertSame('Januar', Format::months('de')[1]);
        $this->assertSame('Montag', Format::days('de')[1]);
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
                        ['code' => 'EUR', 'label' => 'EUR · €', 'name' => 'Euro', 'active' => true],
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
            ->assertFormSet(['language' => 'en', 'missing' => true])
            ->fillForm(['language' => 'en', 'missing' => false, 'search' => $source, 'page' => 1])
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

    public function test_a_language_without_a_built_manifest_still_gets_one(): void
    {
        $manifest = $this->get('/manifest.en.webmanifest')->assertOk();

        $this->assertStringContainsString('"lang": "en"', $manifest->getContent());
        $this->get('/manifest.de.webmanifest')->assertNotFound();
    }
}
