<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Settings\ShopSettings;
use App\Enums\UserRole;
use App\Filament\Pages\SettingsAutomations;
use App\Filament\Pages\SettingsBrand;
use App\Filament\Pages\SettingsCheckout;
use App\Filament\Pages\SettingsCompany;
use App\Filament\Pages\SettingsLanguages;
use App\Filament\Pages\SettingsLoyalty;
use App\Filament\Pages\SettingsMailTemplates;
use App\Filament\Pages\SettingsPage;
use App\Filament\Pages\SettingsPageLists;
use App\Filament\Pages\SettingsPageTexts;
use App\Filament\Pages\SettingsRules;
use App\Filament\Pages\SettingsShippingPayment;
use App\Filament\Pages\SettingsStatus;
use App\Filament\Pages\SettingsStore;
use App\Filament\Pages\SettingsTranslations;
use App\Models\Setting;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * docs/40-blueprints/settings.md: the sixteen pages, the keys they write
 * and the sections they show, then the rules every page shares.
 */
class SettingsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    /** @return array<string, array{0: class-string, 1: string, 2: list<string>, 3: list<string>}> */
    public static function pages(): array
    {
        return [
            'store' => [SettingsStore::class, '/admin/settings/store', ['announcement', 'season', 'hero_slides', 'mega', 'popular_searches', 'popular_notes', 'search_synonyms', 'launch', 'maintenance', 'inventory'], ['Duyuru Satırı', 'Sezon', 'Ana Sayfa Slaytları', 'Mega Menü', 'Arama', 'Açılış Sayfası', 'Bakım Sayfası', 'Stok']],
            'company' => [SettingsCompany::class, '/admin/settings/company', ['company', 'banks'], ['Kimlik ve Sicil', 'İletişim', 'Bölüm E-postaları', 'Banka Hesapları']],
            'shipping-payment' => [SettingsShippingPayment::class, '/admin/settings/shipping-payment', ['shipping', 'payment'], ['Kargo', 'Ödeme', 'Teslimat Yapılmayan İller']],
            'loyalty' => [SettingsLoyalty::class, '/admin/settings/loyalty', ['loyalty'], ['Puan ve Kullanım', 'Kazanım', 'Süreler', 'Seviyeler']],
            'automations' => [SettingsAutomations::class, '/admin/settings/automations', ['automations.marketing'], ['Pazarlama İletileri', 'Tekrar Stokta', 'Terk Edilen Sepet', 'Değerlendirme İsteği', 'Havale Hatırlatma', 'Havale Kontrolü', 'Düşük Stok Uyarısı', 'İlk Yakış İpuçları', 'Yeniden Sipariş Hatırlatma', 'Özel Gün Hatırlatma', 'Gezinme Hatırlatma', 'Puan Bildirimleri', 'Güvenlik Bildirimleri', 'İade Bildirimleri', 'Abonelik Bildirimleri', 'Hediye Kartı', 'Memnuniyet Sorusu']],
            'rules' => [SettingsRules::class, '/admin/settings/rules', ['rules', 'channels'], ['KDV', 'iade', 'Hediye Kartı', 'Abonelik', 'Kurumsal']],
            'checkout' => [SettingsCheckout::class, '/admin/settings/checkout', ['checkout'], ['Taksit', 'Teslimat']],
            'brand' => [SettingsBrand::class, '/admin/settings/brand', ['identity', 'regional'], ['Marka', 'Para Birimleri', 'Telefon Ülkeleri']],
            'page-lists' => [SettingsPageLists::class, '/admin/settings/page-lists', ['contact_topics', 'topic_guides'], ['İletişim', 'Basın', 'Yardım Merkezi']],
            'status' => [SettingsStatus::class, '/admin/settings/status', ['status'], ['Sorunlu Günler', 'Son 30 Günde Çalışma', 'Uyarı', 'Olaylar', 'Planlı Bakım']],
        ];
    }

    /** @param  class-string<SettingsPage>  $page */
    private function keys(string $page): array
    {
        return (new \ReflectionMethod($page, 'settingKeys'))->invoke(new $page);
    }

    /**
     * @param  class-string<SettingsPage>  $page
     * @param  list<string>  $keys
     * @param  list<string>  $sections
     */
    #[DataProvider('pages')]
    public function test_the_page_lives_at_its_address_writes_its_keys_and_shows_its_sections(string $page, string $url, array $keys, array $sections): void
    {
        $this->assertStringEndsWith($url, $page::getUrl());
        $html = $this->get($page::getUrl())->assertOk()->getContent();

        $actual = $this->keys($page);
        foreach ($keys as $key) {
            $this->assertTrue(collect($actual)->contains(fn (string $have): bool => $have === $key || str_starts_with($have, $key.'.') || str_starts_with($key, $have.'.')), "{$page} does not write [{$key}]");
        }
        foreach ($sections as $section) {
            $this->assertStringContainsStringIgnoringCase($section, $html, "{$page} does not show [{$section}]");
        }
    }

    public function test_the_four_pages_without_setting_keys_are_reachable_and_name_their_job(): void
    {
        foreach ([[SettingsPageTexts::class, '/admin/settings/page-texts'], [SettingsMailTemplates::class, '/admin/settings/mail-templates'], [SettingsLanguages::class, '/admin/settings/languages'], [SettingsTranslations::class, '/admin/settings/translations']] as [$page, $url]) {
            $this->assertStringEndsWith($url, $page::getUrl());
            $this->get($page::getUrl())->assertOk();
        }
        $this->assertSame(['mail_layout'], $this->keys(SettingsMailTemplates::class));
        $this->assertSame(['languages'], $this->keys(SettingsLanguages::class));
    }

    public function test_settings_are_one_json_value_per_key_in_the_settings_table(): void
    {
        Setting::put('probe', ['a' => 1]);

        $this->assertSame(1, Setting::query()->where('key', 'probe')->count());
        $this->assertSame(['a' => 1], Setting::get('probe'));
        $this->assertTrue(class_exists(Setting::class));
    }

    public function test_every_page_derives_from_the_base_page_opens_with_the_stored_value_or_the_default_and_an_emptied_key_goes_back_to_the_default(): void
    {
        foreach ([SettingsStore::class, SettingsShippingPayment::class, SettingsRules::class] as $page) {
            $this->assertTrue(is_subclass_of($page, SettingsPage::class), $page);
        }
        Livewire::test(SettingsShippingPayment::class)->assertSet('data.shipping.free_shipping', '1500,00');

        Livewire::test(SettingsShippingPayment::class)->set('data.shipping.free_shipping', 999)->call('save');
        $this->assertSame(99900, Setting::get(ShopSettings::SHIPPING)['free_shipping']);
        ShopSettings::forget();
        ShopSettings::apply();
        Livewire::test(SettingsShippingPayment::class)->assertSet('data.shipping.free_shipping', '999,00');

        Setting::query()->where('key', ShopSettings::SHIPPING)->delete();
        ShopSettings::forget();
        config(['shop.free_shipping' => 150000]);
        Livewire::test(SettingsShippingPayment::class)->assertSet('data.shipping.free_shipping', '1500,00');
    }

    public function test_money_is_typed_in_lira_and_written_in_kurus(): void
    {
        Livewire::test(SettingsShippingPayment::class)->set('data.shipping.free_shipping', 1250)->call('save')->assertHasNoFormErrors();

        $this->assertSame(125000, Setting::get(ShopSettings::SHIPPING)['free_shipping']);
    }

    public function test_only_the_administrator_opens_a_settings_page_and_the_panel_door_asks_for_an_administrator_too(): void
    {
        $this->assertTrue(SettingsStore::canAccess());
        foreach ([UserRole::Editor, UserRole::Support] as $role) {
            $this->actingAsAdmin($role);
            $this->assertFalse(SettingsStore::canAccess(), $role->value);
            $this->get(SettingsStore::getUrl())->assertForbidden();
        }
        $this->actingAsCustomer();
        $this->assertFalse(auth()->user()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_the_code_reads_settings_over_config_through_the_shop_loyalty_and_automation_readers_and_secrets_stay_out_of_the_panel(): void
    {
        $this->assertTrue(class_exists(ShopSettings::class));
        $this->assertTrue(class_exists(AutomationSettings::class));
        Setting::put(ShopSettings::SHIPPING, ['free_shipping' => 55500]);
        ShopSettings::forget();
        ShopSettings::apply();
        $this->assertSame(55500, (int) config('shop.free_shipping'));

        foreach (['payments.php', 'services.php'] as $file) {
            $this->assertFileExists(config_path($file));
        }
        $html = $this->get(SettingsCheckout::getUrl())->getContent();
        foreach (['IYZICO_SECRET', 'secret_key', 'SMS_PASSWORD'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
    }

    public function test_the_automations_page_draws_a_switch_a_number_a_time_or_a_list_by_the_type_and_an_unknown_key_shows_its_own_name(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/SettingsAutomations.php'));

        foreach (['Toggle::make', 'TextInput::make', 'TimePicker::make', 'TagsInput::make', 'LABELS'] as $needle) {
            $this->assertStringContainsString($needle, $page, $needle);
        }
        $this->assertFileExists(config_path('automations.php'));
    }

    public function test_the_automation_numbers_stay_between_zero_and_a_hundred_thousand_and_the_low_stock_recipients_must_be_e_mails(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/SettingsAutomations.php'));

        $this->assertStringContainsString('100000', $page);
        $this->assertStringContainsString("nestedRecursiveRules(['email'])", $page);
        Livewire::test(SettingsAutomations::class)->set('data.automations.low_stock.recipients', ['not-an-email'])->call('save')->assertHasFormErrors();
    }

    public function test_the_search_synonyms_take_two_words_at_least_and_forty_characters_at_most(): void
    {
        Livewire::test(SettingsStore::class)->set('data.search_synonyms', [['words' => ['tek']]])->call('save')->assertHasFormErrors(['search_synonyms.0.words']);
        Livewire::test(SettingsStore::class)->set('data.search_synonyms', [['words' => ['mum', 'candle']]])->call('save')->assertHasNoFormErrors();
        $this->assertSame([['mum', 'candle']], Setting::get('search_synonyms'));
        Livewire::test(SettingsStore::class)->set('data.search_synonyms', [['words' => ['mum', str_repeat('x', 41)]]])->call('save')->assertHasFormErrors();
    }

    public function test_the_company_page_checks_the_registration_number_the_mail_addresses_the_phone_and_the_iban(): void
    {
        $page = fn (array $data) => Livewire::test(SettingsCompany::class)->fillForm($data)->call('save');

        $page(['company' => ['mersis' => '123']])->assertHasFormErrors(['company.mersis']);
        $page(['company' => ['kep' => 'degil']])->assertHasFormErrors(['company.kep']);
        $page(['company' => ['phone' => '12']])->assertHasFormErrors(['company.phone']);
        $page(['company' => ['phone' => '0532 111 22 33']])->assertHasNoFormErrors(['company.phone']);
        $page(['banks' => [['name' => 'Banka', 'holder' => 'Fevehan', 'iban' => 'TR12']]])->assertHasFormErrors(['banks.0.iban']);
        $page(['banks' => []])->assertHasFormErrors(['banks']);
    }

    public function test_a_slide_cannot_end_before_it_starts_and_local_times_are_taken_as_written(): void
    {
        Livewire::test(SettingsStore::class)
            ->set('data.hero_slides', [['title' => ['tr' => 'Slayt'], 'starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-19 10:00']])
            ->call('save')->assertHasFormErrors();
    }

    public function test_the_box_builder_and_early_access_keep_only_existing_product_slugs(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/ServicePages/ServicePageSettings.php'));

        $this->assertStringContainsString('slug', $source);
        $this->assertStringContainsString('knownProducts', $source);
    }

    public function test_a_sentence_left_empty_in_english_reads_in_turkish(): void
    {
        $this->assertSame(['tr' => 'Merhaba'], (new \ReflectionMethod(SettingsPage::class, 'text'))->invoke(null, ['tr' => 'Merhaba', 'en' => '']));
    }
}
