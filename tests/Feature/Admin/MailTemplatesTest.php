<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Pages\SettingsMailTemplates;
use App\Http\Controllers\Dev\MailPreviewController;
use App\Mail\Support\MailCatalog;
use App\Mail\Support\MailLayout;
use App\Models\Setting;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Mail\MailTestCase;

class MailTemplatesTest extends MailTestCase
{
    use ActsAsPanelUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function html(string $template = 'order-confirmation', string $locale = 'tr'): string
    {
        $mail = (new MailPreviewController)->mailable($template);
        $mail->locale($locale);

        return $mail->render();
    }

    public function test_every_mail_has_a_panel_name(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(MailPreviewController::templates()), array_keys(MailCatalog::MAILS));
    }

    public function test_without_settings_the_email_is_the_design_systems(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('background:#131211', $html);
        $this->assertStringNotContainsString('text-align:center', substr($html, 0, (int) strpos($html, '<tr><td class="gutter" style="padding:32px')));
    }

    public function test_the_panel_changes_the_button_the_brand_position_and_the_notes(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsMailTemplates::class)
            ->set('data.mail_layout.button', 'accent')
            ->set('data.mail_layout.align', 'center')
            ->set('data.mail_layout.note.tr', 'Bayram günlerinde kargo bir gün gecikebilir.')
            ->set('data.mail_layout.notes.order-confirmation.tr', 'Siparişiniz özenle paketlenir.')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('accent', Setting::get(MailLayout::KEY)['button']);

        $html = $this->html();
        $this->assertStringContainsString('background:#142D22', $html);
        $this->assertStringContainsString('text-align:center', $html);
        $this->assertStringContainsString('Bayram günlerinde kargo bir gün gecikebilir.', $html);
        $this->assertStringContainsString('Siparişiniz özenle paketlenir.', $html);
        $this->assertStringNotContainsString('Siparişiniz özenle paketlenir.', $this->html('shipped'));
        $this->assertStringNotContainsString('Bayram günlerinde', $this->html('order-confirmation', 'en'));
    }

    public function test_the_defaults_remove_the_setting(): void
    {
        Setting::put(MailLayout::KEY, ['button' => 'accent', 'align' => 'left']);
        $this->actingAsAdmin();

        Livewire::test(SettingsMailTemplates::class)
            ->set('data.mail_layout.button', 'ink')
            ->call('save');

        $this->assertNull(Setting::get(MailLayout::KEY));
    }

    public function test_the_preview_draws_unsaved_values_and_changes_nothing(): void
    {
        $this->actingAsAdmin();

        $page = Livewire::test(SettingsMailTemplates::class)
            ->set('data.mail_layout.notes.order-confirmation.tr', 'Taslak notu görünür.')
            ->set('data.preview.mail', 'order-confirmation');

        $page->assertSeeHtml('Taslak notu görünür.');
        $this->assertNull(Setting::get(MailLayout::KEY));
        $this->assertStringNotContainsString('Taslak notu görünür.', $this->html());
    }

    public function test_a_draft_is_kept_until_it_is_published(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SettingsMailTemplates::class)
            ->set('data.mail_layout.button', 'accent')
            ->callAction('saveDraft');

        $this->assertSame('accent', Setting::get('mail_layout_draft')['button']);
        $this->assertNull(Setting::get(MailLayout::KEY));

        Livewire::test(SettingsMailTemplates::class)->call('save');
        $this->assertNull(Setting::get('mail_layout_draft'));
    }

    public function test_only_an_administrator_opens_the_page(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $this->get(SettingsMailTemplates::getUrl())->assertForbidden();

        $this->actingAsAdmin();
        $this->get(SettingsMailTemplates::getUrl())->assertOk();
    }
}
