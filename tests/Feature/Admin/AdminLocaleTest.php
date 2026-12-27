<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Filament\Pages\SettingsRules;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\Setting;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/** The panel's language follows the staff member's choice in the user menu. */
class AdminLocaleTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_panel_is_turkish_until_the_user_switches_to_english_and_back(): void
    {
        $admin = $this->actingAsAdmin();

        $this->get(SettingsRules::getUrl())->assertOk()->assertSee('Satış Kuralları Ayarları');

        $this->post(route('admin-locale', ['locale' => 'en']))->assertRedirect();

        $this->assertSame('en', $admin->fresh()->locale);
        $this->get(SettingsRules::getUrl())->assertOk()->assertSee('Sales Rules Settings')->assertDontSee('Satış Kuralları Ayarları');

        $this->post(route('admin-locale', ['locale' => 'tr']))->assertRedirect();
        $this->get(SettingsRules::getUrl())->assertOk()->assertSee('Satış Kuralları Ayarları');
    }

    public function test_a_list_keeps_the_users_language_after_a_click_on_a_tab(): void
    {
        $this->actingAsAdmin()->forceFill(['locale' => 'en'])->save();
        Order::factory()->create(['status' => OrderStatus::Processing]);

        $page = $this->get(OrderResource::getUrl('index'))->assertOk()->assertSee('Being Prepared');

        // The browser's next request starts in the shop's own language, as every request does.
        app()->setLocale(Locales::DEFAULT);

        $update = $this->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
            'components' => [[
                'snapshot' => $this->snapshotOf((string) $page->getContent(), ListOrders::class),
                'updates' => ['activeTab' => OrderStatus::Processing->value],
                'calls' => [],
            ]],
        ])->assertOk();

        $html = (string) $update->json('components.0.effects.html');

        $this->assertStringContainsString('Being Prepared', $html);
        $this->assertStringNotContainsString('Hazırlanıyor', $html);
    }

    public function test_a_customer_cannot_use_the_panel_language_switch(): void
    {
        $this->actingAsCustomer();

        $this->post(route('admin-locale', ['locale' => 'en']))->assertForbidden();
    }

    public function test_only_the_panels_own_languages_are_accepted(): void
    {
        $this->actingAsAdmin();

        $this->post('/admin/language/de')->assertNotFound();
        $this->post('/admin/language/xx')->assertNotFound();
    }

    public function test_a_customer_language_that_is_on_is_managed_in_the_panel_but_never_worn_by_it(): void
    {
        Setting::put('languages', ['de' => ['name' => 'Deutsch', 'region' => 'Deutschland', 'active' => true]]);
        Locales::refresh();

        $this->assertSame(['tr', 'en'], Locales::panel());
        $this->assertTrue(Locales::isActive('de'));
        $this->assertFalse(Locales::hasPanel('de'));

        $admin = $this->actingAsAdmin();
        $admin->forceFill(['locale' => 'de'])->save();

        $this->get(SettingsRules::getUrl())->assertOk()->assertSee('Satış Kuralları Ayarları');
        $this->post('/admin/language/de')->assertNotFound();
        $this->assertSame('de', $admin->fresh()->locale);
    }

    public function test_english_leaves_the_panel_when_it_is_turned_off(): void
    {
        Setting::put('languages', ['en' => ['name' => 'English', 'region' => 'International', 'active' => false]]);
        Locales::refresh();

        $admin = $this->actingAsAdmin();
        $admin->forceFill(['locale' => 'en'])->save();

        $this->assertSame(['tr'], Locales::panel());
        $this->get(SettingsRules::getUrl())->assertOk()->assertSee('Satış Kuralları Ayarları');
        $this->post(route('admin-locale', ['locale' => 'en']))->assertForbidden();
    }

    /**
     * The state a Livewire component of the page sends back with its next request.
     *
     * @param  class-string  $component
     */
    private function snapshotOf(string $html, string $component): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $found);

        foreach ($found[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES);

            if ((json_decode($snapshot, true)['memo']['name'] ?? null) === $component) {
                return $snapshot;
            }
        }

        $this->fail("The page has no {$component} component.");
    }
}
