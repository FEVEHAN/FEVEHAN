<?php

namespace Tests\Feature\Admin;

use App\Domain\Content\TextOverrides;
use App\Enums\UserRole;
use App\Filament\Pages\SettingsPageTexts;
use App\Models\TextOverride;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Pages\Content\ContentPageTestCase;

class PageTextsTest extends ContentPageTestCase
{
    use ActsAsPanelUser;

    public function test_page_sentences_are_found_in_the_template_and_its_partials(): void
    {
        $sentences = TextOverrides::sentences('pages.content.contact');

        $this->assertContains('Yazmadan Önce', $sentences);
        $this->assertContains('Siparişim Nerede?', $sentences);
        /* A page with a form in İçerik is worded there. */
        $this->assertNotContains('Bizimle Çalışmak', TextOverrides::sentences('pages.content.careers'));
    }

    public function test_tokens_of_a_sentence_are_listed(): void
    {
        $this->assertSame([':hours'], TextOverrides::tokens(':hours; yılbaşı dönemi dışında hafta sonu çalışma yok.'));
        $this->assertSame(['<0>', '</0>'], TextOverrides::tokens('Hesabınız var mı? <0>Giriş Yapın</0>'));
    }

    public function test_an_override_changes_the_page_in_turkish_and_english_at_once(): void
    {
        $this->get('/iletisim/')->assertOk()->assertSee('Yazmadan Önce');

        TextOverride::factory()->create([
            'locale' => 'tr',
            'source' => 'Yazmadan Önce',
            'source_hash' => TextOverrides::hash('Yazmadan Önce'),
            'value' => 'Bize Yazmadan Önce',
        ]);
        TextOverride::factory()->create([
            'locale' => 'en',
            'source' => 'Yazmadan Önce',
            'source_hash' => TextOverrides::hash('Yazmadan Önce'),
            'value' => 'Read Before Writing',
        ]);

        $this->get('/iletisim/')->assertOk()->assertSee('Bize Yazmadan Önce')->assertDontSee('>Yazmadan Önce<', false);
        $this->get('/en/contact/')->assertOk()->assertSee('Read Before Writing');
    }

    public function test_the_panel_saves_a_changed_sentence_and_removes_it_when_reset(): void
    {
        $this->actingAsAdmin();
        $hash = TextOverrides::hash('Yazmadan Önce');

        Livewire::test(SettingsPageTexts::class)
            ->set('data.page', 'pages.content.contact')
            ->set('data.tr.'.$hash, 'Bize Yazmadan Önce')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('text_overrides', ['locale' => 'tr', 'source_hash' => $hash, 'value' => 'Bize Yazmadan Önce']);
        $this->get('/iletisim/')->assertSee('Bize Yazmadan Önce');

        Livewire::test(SettingsPageTexts::class)
            ->set('data.page', 'pages.content.contact')
            ->set('data.tr.'.$hash, 'Yazmadan Önce')
            ->call('save');

        $this->assertDatabaseMissing('text_overrides', ['source_hash' => $hash, 'locale' => 'tr']);
        $this->get('/iletisim/')->assertSee('Yazmadan Önce');
    }

    public function test_a_sentence_must_keep_its_placeholders(): void
    {
        $this->actingAsAdmin();
        $source = '{1} :days gün içinde, ücretsiz.|[0,*] :days gün içinde, ücretsiz.';

        Livewire::test(SettingsPageTexts::class)
            ->set('data.page', 'pages.content.contact')
            ->set('data.tr.'.TextOverrides::hash($source), '{1} Ücretsiz.|[0,*] Ücretsiz.')
            ->call('save')
            ->assertHasErrors(['data.tr.'.TextOverrides::hash($source)]);

        $this->assertDatabaseCount('text_overrides', 0);
    }

    public function test_only_administrators_open_the_page(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $this->get(SettingsPageTexts::getUrl())->assertForbidden();

        $this->actingAsAdmin();
        $this->get(SettingsPageTexts::getUrl())->assertOk();
    }
}
