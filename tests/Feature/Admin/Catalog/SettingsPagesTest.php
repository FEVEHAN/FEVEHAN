<?php

namespace Tests\Feature\Admin\Catalog;

use App\Domain\Content\Blog\TopicGuides;
use App\Domain\Content\ContactTopics;
use App\Domain\Content\Pages\EventsPage;
use App\Domain\Settings\ShopSettings;
use App\Enums\UserRole;
use App\Filament\Pages\SettingsAutomations;
use App\Filament\Pages\SettingsBrand;
use App\Filament\Pages\SettingsCheckout;
use App\Filament\Pages\SettingsCompany;
use App\Filament\Pages\SettingsLoyalty;
use App\Filament\Pages\SettingsPageLists;
use App\Filament\Pages\SettingsRules;
use App\Filament\Pages\SettingsShippingPayment;
use App\Filament\Pages\SettingsStatus;
use App\Filament\Pages\SettingsStore;
use App\Filament\Resources\CorporatePages\Pages\EditCorporatePage;
use App\Filament\Resources\Pages\Pages\EditSitePage;
use App\Filament\Resources\ServicePages\Pages\EditServicePage;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\City;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\View\Storefront;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class SettingsPagesTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase, RequestsSlashAddresses;

    private const PAGES = [
        SettingsStore::class,
        SettingsCompany::class,
        SettingsShippingPayment::class,
        SettingsRules::class,
        SettingsCheckout::class,
        SettingsBrand::class,
        SettingsPageLists::class,
        SettingsLoyalty::class,
        SettingsAutomations::class,
        SettingsStatus::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_every_settings_section_stacks_its_heading_above_the_fields(): void
    {
        $this->actingAsAdmin();

        foreach (self::PAGES as $page) {
            $this->assertStringNotContainsString('fi-aside', (string) $this->get($page::getUrl())->assertOk()->getContent(), $page);
        }
    }

    public function test_only_administrators_open_the_settings(): void
    {
        $this->actingAsAdmin();

        foreach (self::PAGES as $page) {
            $this->get($page::getUrl())->assertOk();
        }

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(SettingsStore::getUrl())->assertForbidden();

        $this->actingAsCustomer();
        $this->get(SettingsShippingPayment::getUrl())->assertForbidden();
    }

    public function test_every_settings_page_saves_its_defaults_unchanged(): void
    {
        $this->actingAsAdmin();
        Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'kis-bahcesi', 'en' => 'winter-garden']]);

        foreach ((array) config('payments.regions.extra_days.1') as $id) {
            City::factory()->create(['id' => $id]);
        }

        foreach (self::PAGES as $page) {
            Livewire::test($page)->call('save')->assertHasNoFormErrors();
        }

        $this->assertSame(150000, Setting::get(ShopSettings::SHIPPING)['free_shipping']);
        $this->assertSame(['tr' => 'Üye'], ['tr' => Setting::get(ShopSettings::LOYALTY)['tiers']['member']['name']]);
        $this->assertTrue(Setting::get('automations.reviews')['enabled']);
    }

    public function test_the_store_page_writes_the_announcement_season_slides_and_synonyms(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsStore::class)
            ->fillForm([
                'announcement' => ['mode' => 'custom', 'text' => ['tr' => 'Kargo bedava', 'en' => '']],
                'season' => ['name' => ['tr' => 'Anneler Günü', 'en' => 'Mother’s Day'], 'goal' => ['tr' => '', 'en' => ''], 'theme' => 'love', 'last_order' => '2027-05-05'],
                'hero_slides' => [[
                    'title' => ['tr' => 'Bahar Kokuları', 'en' => 'Spring Scents'],
                    'eyebrow' => ['tr' => '', 'en' => ''],
                    'actions' => [['label' => ['tr' => 'Keşfet', 'en' => 'Explore'], 'href' => '/mum/']],
                    'shape' => 'jar',
                    'tone' => 'wax',
                    'starts_at' => '2027-03-01',
                ]],
                'search_synonyms' => [['words' => ['mum', 'kandil']], ['words' => ['tütsü']]],
                'popular_searches' => ['Sedir', 'Lavanta'],
                'inventory' => ['low_stock_threshold' => 8, 'stock_alert_in_lists' => false],
            ])
            ->call('save')
            ->assertHasFormErrors(['search_synonyms.1.words'])
            ->fillForm(['search_synonyms' => [['words' => ['mum', 'kandil']]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['tr' => 'Kargo bedava'], Setting::get('announcement'));
        $this->assertSame(['tr' => 'Anneler Günü', 'en' => 'Mother’s Day'], Setting::get('season')['name']);
        $this->assertSame('2027-05-05', Setting::get('season')['last_order']);
        $this->assertSame('love', Setting::get('season')['theme']);
        $this->assertArrayNotHasKey('goal', Setting::get('season'));
        $this->assertSame([['mum', 'kandil']], Setting::get('search_synonyms'));
        $this->assertSame(['tr' => 'Keşfet', 'en' => 'Explore'], Setting::get('hero_slides')[0]['actions'][0]['label']);
        $this->assertSame('2027-03-01', Setting::get('hero_slides')[0]['starts_at']);
        $this->assertArrayNotHasKey('eyebrow', Setting::get('hero_slides')[0]);

        ShopSettings::apply();

        $this->assertSame(8, config('shop.low_stock_threshold'));
        $this->assertFalse(config('shop.stock_alert_in_lists'));
        $this->assertSame(['Sedir', 'Lavanta'], config('shop.popular_searches'));

        Livewire::test(SettingsStore::class)
            ->fillForm(['announcement' => ['mode' => 'off']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(Setting::get('announcement'), json_encode(Setting::query()->where('key', 'announcement')->value('value')));
    }

    public function test_the_store_page_keeps_the_showcase_picked_for_a_category_in_its_order(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create(['name' => ['tr' => 'Tütsü', 'en' => 'Incense'], 'slug' => ['tr' => 'tutsu', 'en' => 'incense'], 'parent_id' => null]);
        $first = Product::factory()->for($category)->create(['slug' => ['tr' => 'sedir-tutsusu', 'en' => 'cedar-incense'], 'status' => 'active', 'availability' => 'available', 'published_at' => now()->subDay()]);
        $second = Product::factory()->for($category)->create(['slug' => ['tr' => 'amber-tutsusu', 'en' => 'amber-incense'], 'status' => 'active', 'availability' => 'available', 'published_at' => now()->subDay()]);
        Product::factory()->for($category)->create(['slug' => ['tr' => 'taslak-tutsu', 'en' => 'draft-incense'], 'status' => 'draft']);
        Setting::put('mega', ['layout' => 'products', 'counts' => false, 'promo' => true, 'products' => ['tutsu' => ['taslak-tutsu', 'hic-olmamis-tutsu']]]);

        Livewire::test(SettingsStore::class)
            ->assertFormSet(['mega.products.tutsu' => []])
            ->assertSee('Tütsü Vitrini')
            ->fillForm(['mega.products.tutsu' => ['amber-tutsusu', 'sedir-tutsusu']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['amber-tutsusu', 'sedir-tutsusu', 'taslak-tutsu'], Setting::get('mega')['products']['tutsu']);
        $this->assertFalse(Setting::get('mega')['counts']);

        app()->forgetScopedInstances();
        $this->assertSame([$second->id, $first->id], app(Storefront::class)->bestSellers($category->fresh())->modelKeys());
    }

    public function test_the_season_days_keep_their_order_and_a_passed_last_order_day_is_pointed_out(): void
    {
        $this->actingAsAdmin();
        $this->travelTo('2026-12-25 10:00:00');
        Setting::put('season', ['name' => ['tr' => 'Yılbaşı', 'en' => 'New Year'], 'last_order' => '2026-12-22', 'day' => '2026-12-31']);

        Livewire::test(SettingsStore::class)
            ->assertSee('Son sipariş günü geçti')
            ->fillForm(['season.last_order' => '2027-02-10', 'season.day' => '2027-02-09', 'season.label_last' => '2027-02-11'])
            ->assertDontSee('Son sipariş günü geçti')
            ->call('save')
            ->assertHasFormErrors(['season.day', 'season.label_last'])
            ->fillForm(['season.day' => '2027-02-14', 'season.label_last' => '2027-02-08'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2027-02-10', Setting::get('season')['last_order']);
        $this->assertSame('2027-02-14', Setting::get('season')['day']);
        $this->assertSame('2027-02-08', Setting::get('season')['label_last']);
    }

    public function test_shipping_amounts_are_stored_in_kurus_and_override_the_config(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsShippingPayment::class)
            ->fillForm([
                'shipping' => ['free_shipping' => '1750', 'shipping_fee' => '89,90'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(175000, Setting::get('shipping')['free_shipping']);
        $this->assertSame(8990, Setting::get('shipping')['shipping_fee']);

        ShopSettings::apply();

        $this->assertSame(175000, config('shop.free_shipping'));
    }

    public function test_sales_rules_override_the_config_and_empty_channels_keep_the_defaults(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsRules::class)
            ->fillForm([
                'rules' => ['vat_rate' => '10', 'return_days' => '21', 'gift_card' => ['min' => '100', 'max' => '2500,50']],
                'channels' => ['team_emails' => ['info@fevehan.com']],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        ShopSettings::apply();

        $this->assertSame(10, config('shop.vat_rate'));
        $this->assertSame(21, config('shop.return_days'));
        $this->assertSame(['min' => 10000, 'max' => 250050, 'years' => 2], config('shop.gift_card'));
        $this->assertSame(['info@fevehan.com'], config('shop.team_emails'));
        $this->assertSame([1, 2, 3], config('shop.subscription.intervals'));
        $this->assertArrayHasKey('Instagram', config('shop.social'));
    }

    public function test_package_prices_and_texts_are_changed_in_the_panel_by_id(): void
    {
        $this->actingAsAdmin();

        Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'kis-bahcesi', 'en' => 'winter-garden']]);

        $page = Livewire::test(EditServicePage::class, ['record' => 'events']);
        $state = $page->get('data.settings.events_packages');

        $this->assertSame('mini', EventsPage::PACKAGES[0]['value']);
        $first = array_key_first($state);

        $state[$first]['price'] = '300';
        $state[$first]['title']['en'] = 'Mini Candle Gift';
        $state[$first]['items']['tr'] = "90 g mum\nKraft kutu";

        $page->set('data.settings.events_packages', $state)->call('save')->assertHasNoFormErrors();

        $this->assertSame(30000, EventsPage::packages()[0]['price']);
        $this->assertSame(['90 g mum', 'Kraft kutu'], EventsPage::packages()[0]['items']);
        $this->assertSame('Mini Mum', EventsPage::packages()[0]['title']);
        $this->assertSame(29000, EventsPage::packages()[1]['price']);

        app()->setLocale('en');
        $this->assertSame('Mini Candle Gift', EventsPage::packages()[0]['title']);
    }

    public function test_company_details_reach_the_pages_in_both_languages(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsCompany::class)
            ->fillForm(['company' => ['mersis' => '123', 'phone' => 'yok', 'hours' => 'sabah']])
            ->call('save')
            ->assertHasFormErrors(['company.mersis', 'company.phone', 'company.hours'])
            ->fillForm([
                'company' => [
                    'legal' => 'Kış Bahçesi AŞ',
                    'mersis' => '0123456789012345',
                    'phone' => '0216 555 44 33',
                    'whatsapp' => '0532 111 22 33',
                    'hours' => '10:00 - 17:30',
                    'tax' => ['tr' => 'Üsküdar Vergi Dairesi 1234567890', 'en' => 'Üsküdar Tax Office 1234567890'],
                ],
                'banks' => [['name' => 'Örnek Bank', 'holder' => 'Kış Bahçesi AŞ', 'iban' => 'tr12 3456 7890 1234 5678 9012 34']],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('TR12 3456 7890 1234 5678 9012 34', config('shop.banks.0.iban'));
        $this->assertSame('+902165554433', config('shop.company.phone_e164'));
        $this->assertSame('https://wa.me/905321112233', config('shop.company.whatsapp'));
        $this->assertSame('10:00–17:30', config('shop.company.hours'));

        $this->get('/hakkimizda/')->assertOk()->assertSee('Kış Bahçesi AŞ')->assertSee('Üsküdar Vergi Dairesi 1234567890');
        $this->get('/en/about/')->assertOk()->assertSee('Üsküdar Tax Office 1234567890');
    }

    public function test_a_tier_keeps_exactly_the_benefits_written(): void
    {
        $this->actingAsAdmin();

        $component = Livewire::test(SettingsLoyalty::class);
        $tiers = $component->get('data.loyalty.tiers');
        $gold = array_key_last($tiers);
        $tiers[$gold]['benefits'] = "Ücretsiz kargo\nErken erişim";

        $component->fillForm(['loyalty' => ['tiers' => $tiers, 'review_points' => 30]])
            ->call('save')
            ->assertHasNoFormErrors();

        ShopSettings::apply();

        $this->assertSame(30, config('loyalty.review_points'));
        $this->assertSame(['Ücretsiz kargo', 'Erken erişim'], config('loyalty.tiers.gold.benefits'));
    }

    public function test_service_pages_and_the_status_board_are_written_in_the_shapes_their_pages_read(): void
    {
        $this->actingAsAdmin();
        Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'ilk-kar', 'en' => 'first-snow']]);

        Livewire::test(EditCorporatePage::class, ['record' => 'recalls'])
            ->fillForm(['settings' => [
                'recalls' => ['open' => [[
                    'title' => ['tr' => 'Kibrit Kutusu', 'en' => ''],
                    'product' => ['tr' => 'Kibrit, Ekim partisi', 'en' => ''],
                    'risk' => ['tr' => 'Kutu ıslanabilir.', 'en' => ''],
                    'action' => ['tr' => 'Değiştiriyoruz.', 'en' => ''],
                    'timeline' => [['stage' => ['tr' => 'Duyuru', 'en' => ''], 'date' => ['tr' => '18 Aralık 2026', 'en' => ''], 'state' => 'current']],
                ]], 'past' => []],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditSitePage::class, ['record' => 'early-access'])
            ->fillForm(['settings' => [
                'early_access' => ['products' => ['ilk-kar'], 'notify' => 'kis-2027'],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([['tr' => 'Duyuru'], ['tr' => '18 Aralık 2026'], 'current'], Setting::get('recalls')['open'][0]['timeline'][0]);
        $this->assertSame(['ilk-kar'], Setting::get('early_access')['products']);
        $this->assertNull(Setting::get('stockists'));

        Livewire::test(SettingsStatus::class)
            ->fillForm([
                'status' => [
                    'services' => ['shipping' => ['state' => 'warning', 'problems' => [['day' => now()->toDateString(), 'level' => 'minor']]]],
                    'incidents' => [[
                        'title' => ['tr' => 'Kargo takibi gecikiyor', 'en' => ''],
                        'state' => 'monitoring',
                        'started_at' => '2026-12-16 10:20',
                        'updates' => [['at' => '2026-12-16 11:40', 'text' => ['tr' => 'Firma düzeltiyor.', 'en' => '']]],
                    ]],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $status = Setting::get('status');

        $this->assertSame('warning', $status['services']['shipping']['state']);
        $this->assertCount(30, $status['services']['shipping']['days']);
        $this->assertSame('minor', end($status['services']['shipping']['days']));
        $this->assertSame('2026-12-16 10:20', $status['incidents'][0]['started_at']);
        $this->assertStringStartsWith('inc-', $status['incidents'][0]['id']);
        $this->assertArrayNotHasKey('web', $status['services']);
    }

    public function test_an_automation_switch_is_saved_over_its_default(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsAutomations::class)
            ->fillForm(['automations' => ['reviews' => ['enabled' => false, 'request_delay' => 5]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(Setting::get('automations.reviews')['enabled']);
        $this->assertSame(5, Setting::get('automations.reviews')['request_delay']);
        $this->assertNull(Setting::get('automations.sms'));
    }

    public function test_the_checkout_page_changes_instalments_carriers_regions_and_pickup_points(): void
    {
        $this->actingAsAdmin();
        City::factory()->create(['id' => 34]);

        Livewire::test(SettingsCheckout::class)
            ->fillForm([
                'checkout' => [
                    'min_instalment' => '250,00',
                    'installments' => [['count' => 1, 'rate' => '0'], ['count' => 4, 'rate' => '3.5']],
                    'delivery_days' => 7,
                    'link_days' => 2,
                    'carriers' => [['key' => 'yurtici', 'from' => 2, 'to' => 3, 'saturday' => false, 'surcharge' => '25']],
                    'regions' => [['days' => 2, 'cities' => [34]]],
                    'pickup' => ['carrier' => 'yurtici', 'hold_days' => 5, 'points' => [['code' => 'KM-1', 'label' => 'Kadıköy Kargomat']]],
                    'wallets' => ['express' => ['bkm'], 'device' => ['applepay']],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['yurtici' => ['days' => [2, 3], 'saturday' => false, 'surcharge' => 2500]], Setting::get(ShopSettings::CHECKOUT)['carriers']);
        $this->assertSame([2 => [34]], Setting::get(ShopSettings::CHECKOUT)['regions']['extra_days']);
        $this->assertSame(['KM-1' => 'Kadıköy Kargomat'], Setting::get(ShopSettings::CHECKOUT)['pickup']['points']);

        ShopSettings::forget();
        ShopSettings::apply();

        $this->assertSame(25000, config('payments.min_instalment'));
        $this->assertSame(7, config('payments.delivery_days'));
        $this->assertSame([2, 3], config('payments.carriers.yurtici.days'));
        $this->assertSame(['KM-1' => 'Kadıköy Kargomat'], config('payments.pickup.points'));
        $this->assertSame(['applepay'], config('payments.wallets.device'));
        $this->assertSame('3.5', (string) config('payments.installments.4'));
    }

    public function test_a_second_press_picture_with_the_same_name_does_not_replace_the_first(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');
        Storage::disk('public')->put('press/photo.jpg', 'first');
        $press = Page::factory()->create(['key' => 'press']);

        $component = Livewire::test(EditCorporatePage::class, ['record' => $press->getRouteKey()]);
        $set = array_key_first($component->get('data.settings.press_sets'));
        $component->set("data.settings.press_sets.{$set}.files", [UploadedFile::fake()->image('photo.jpg')])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('first', Storage::disk('public')->get('press/photo.jpg'));
        Storage::disk('public')->assertExists('press/photo-2.jpg');
    }

    public function test_an_uploaded_logo_is_still_there_when_the_brand_page_is_saved_again(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');
        Storage::disk('public')->put('brand/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        Setting::put(ShopSettings::IDENTITY, ['brand' => 'FEVEHAN', 'logo' => ['src' => 'https://eski-adres.test/storage/brand/logo.svg', 'width' => 120, 'height' => 32]]);
        ShopSettings::forget();
        ShopSettings::apply();

        Livewire::test(SettingsBrand::class)->call('save')->assertHasNoFormErrors();

        $this->assertStringEndsWith('/storage/brand/logo.svg', Setting::get(ShopSettings::IDENTITY)['logo']['src']);
    }

    public function test_the_logo_can_be_removed_again(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');
        Storage::disk('public')->put('brand/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $url = 'https://eski-adres.test/storage/brand/logo.svg';
        Setting::put(ShopSettings::IDENTITY, ['brand' => 'FEVEHAN', 'logo' => ['src' => $url, 'inverse' => $url, 'width' => 120, 'height' => 32]]);
        ShopSettings::forget();
        ShopSettings::apply();

        Livewire::test(SettingsBrand::class)
            ->set('data.identity.logo.src', [])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertArrayNotHasKey('logo', Setting::get(ShopSettings::IDENTITY));
    }

    public function test_an_extra_logo_without_the_main_one_is_refused_instead_of_being_dropped(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');

        Livewire::test(SettingsBrand::class)
            ->fillForm(['identity' => ['logo' => ['email' => UploadedFile::fake()->image('e-posta.png')]]])
            ->call('save')
            ->assertHasFormErrors(['identity.logo.src' => 'required']);
    }

    public function test_the_brand_page_changes_the_name_currencies_and_phone_countries(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsBrand::class)
            ->fillForm([
                'identity' => ['brand' => 'FEVEHAN', 'logo' => ['width' => null, 'height' => null]],
                'regional' => [
                    'currencies' => [['code' => 'TRY', 'label' => 'TL · ₺', 'name' => 'Türk lirası', 'active' => true], ['code' => 'GBP', 'label' => 'GBP · £', 'name' => 'Sterlin', 'rate' => 68.4, 'active' => true]],
                    'phone_countries' => [['country' => 'TR', 'dial' => '+90']],
                    'phone_countries_more' => [['country' => 'DE', 'dial' => '+49']],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        ShopSettings::forget();
        ShopSettings::apply();

        $this->assertSame('FEVEHAN', config('shop.brand'), 'the name is fixed in code');
        $this->assertNull(config('shop.logo'));
        $this->assertSame(['TRY', 'GBP'], array_keys(config('shop.currencies')));
        $this->assertSame(['TR' => '+90'], config('shop.phone_countries'));
        $this->assertSame(['DE' => '+49'], config('shop.phone_countries_more'));

        Livewire::test(SettingsBrand::class)
            ->fillForm(['regional' => ['currencies' => [['code' => 'USD', 'label' => 'USD · $', 'name' => 'Dolar']]]])
            ->call('save')
            ->assertHasFormErrors(['regional.currencies']);
    }

    public function test_the_page_lists_replace_the_built_in_lists(): void
    {
        $this->actingAsAdmin();
        Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'kis-bahcesi', 'en' => 'winter-garden']]);

        Livewire::test(SettingsPageLists::class)
            ->fillForm([
                ContactTopics::SETTING => [
                    ['code' => 'wholesale', 'title' => ['tr' => 'Toptan Satış', 'en' => 'Wholesale']],
                    ['code' => 'other', 'title' => ['tr' => 'Başka', 'en' => 'Else']],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['wholesale' => 'Toptan Satış', 'other' => 'Başka'], ContactTopics::options());
        $this->assertSame('wholesale', ContactTopics::fromQuery('wholesale'));
        $this->assertNull(ContactTopics::fromQuery('order'));
    }

    public function test_a_topic_guide_comes_from_the_panel_once_saved(): void
    {
        $this->actingAsAdmin();

        $category = BlogCategory::factory()->create(['slug' => ['tr' => 'bakim', 'en' => 'care']]);

        $this->assertStringContainsString('Bakım Rehberi', TopicGuides::for($category)['line']);

        Setting::put(TopicGuides::SETTING, [['slug' => 'bakim', 'route' => 'ingredients', 'line' => ['tr' => 'Malzemeler: <0>Malzemelerimiz</0>']]]);

        $guide = TopicGuides::for($category);

        $this->assertSame('Malzemeler: <0>Malzemelerimiz</0>', $guide['line']);
        $this->assertSame(route('ingredients'), $guide['href']);
    }

    public function test_the_brand_page_stores_an_uploaded_logo_and_the_pages_use_it(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');

        Livewire::test(SettingsBrand::class)
            ->fillForm([
                'identity' => ['brand' => 'FEVEHAN', 'logo' => ['src' => UploadedFile::fake()->image('logo.png', 240, 64), 'width' => 120, 'height' => 32]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        ShopSettings::forget();
        ShopSettings::apply();

        $logo = config('shop.logo');

        $this->assertStringStartsWith('/storage/brand/', $logo['src']);
        $this->assertSame($logo['src'], $logo['inverse']);
        $this->assertSame([120, 32], [$logo['width'], $logo['height']]);

        $this->get(route('home'))->assertOk()->assertSee($logo['src'], false);
    }
}
