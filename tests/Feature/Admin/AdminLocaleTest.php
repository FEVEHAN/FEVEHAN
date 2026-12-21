<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\SettingsRules;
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

    public function test_a_customer_cannot_use_the_panel_language_switch(): void
    {
        $this->actingAsCustomer();

        $this->post(route('admin-locale', ['locale' => 'en']))->assertForbidden();
    }

    public function test_only_the_shops_languages_are_accepted(): void
    {
        $this->actingAsAdmin();

        $this->post('/admin/language/de')->assertNotFound();
    }
}
