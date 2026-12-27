<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\SearchIndex;
use App\Domain\Content\TextOverrides;
use App\Domain\Settings\ShopSettings;
use App\Filament\Pages\SettingsPageTexts;
use App\Filament\Pages\SettingsTranslations;
use App\Models\Setting;
use App\Models\TextOverride;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Pages\Content\ContentPageTestCase;

/**
 * Ayarlar › Çeviriler and Ayarlar › Sayfa Metinleri as the place where the
 * team words the site in another language: what a save may contain, what
 * it leaves alone, how a change is seen and undone, and that the page, the
 * scripts and the search index show it at once in that language only.
 */
class TranslationsPanelTest extends ContentPageTestCase
{
    use ActsAsPanelUser;

    private const PLURAL = '{1} :count ürün|[0,*] :count ürün';

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
    }

    /** The list filtered to one sentence, every sentence shown. */
    private function listed(string $source, string $language = 'en'): Testable
    {
        return Livewire::test(SettingsTranslations::class)
            ->set('data.language', $language)
            ->set('data.show', 'all')
            ->set('data.search', $source);
    }

    private function override(string $source, string $value, string $locale = 'en'): TextOverride
    {
        return TextOverride::factory()->create(['locale' => $locale, 'source' => $source, 'source_hash' => TextOverrides::hash($source), 'value' => $value]);
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: ?string, 4: bool}> */
    public static function acceptedLines(): array
    {
        return [
            'English leaves the Turkish case ending out' => [':date:suffix teslim', 'Arrives on :date', 'en', 'Delivered on :date', true],
            'tags in another order' => ['Hesabınız var mı? <0>Giriş Yapın</0>', '<0>Sign in</0> if you have an account', 'en', null, true],
            'a counted sentence with its conditions' => [self::PLURAL, '{1} :count item|[0,*] :count items', 'en', '{1} :count product|[0,*] :count products', true],
            'one form for every number' => [self::PLURAL, ':count items', 'en', '{1} :count product|[0,*] :count products', true],
            'English counts although Turkish has one form' => [':count davet', '{1} :count invite|[0,*] :count invites', 'en', '{1} :count invitation|[0,*] :count invitations', true],
            'a quotation mark and an ampersand are text' => ['Sepete Ekle', 'Add to "Cart" & go', 'en', 'Add to Cart', true],
            'a placeholder is lost' => [':days gün içinde, ücretsiz.', 'Free.', 'en', null, false],
            'Turkish keeps its own case ending' => [':date:suffix teslim', ':date teslim', 'tr', null, false],
            'the divider is lost' => [self::PLURAL, '{1} :count item [0,*] :count items', 'en', '{1} :count product|[0,*] :count products', false],
            'a condition is lost' => [self::PLURAL, ':count item|[0,*] :count items', 'en', '{1} :count product|[0,*] :count products', false],
            'a condition is broken' => [self::PLURAL, '{1 :count item|[0,*] :count items', 'en', '{1} :count product|[0,*] :count products', false],
            'no form for the other numbers' => [self::PLURAL, '{1} :count item|{2} :count items', 'en', '{1} :count product|[0,*] :count products', false],
            'conditions in a sentence that is not counted' => ['Sepete Ekle', '{1} Add|[0,*] Add all', 'en', 'Add to Cart', false],
            'a tag is not closed' => ['Hesabınız var mı? <0>Giriş Yapın</0>', 'Have an account? <0>Sign in', 'en', null, false],
            'a tag the sentence does not have' => ['Hesabınız var mı? <0>Giriş Yapın</0>', 'Have an account? <0>Sign in</0> <1>now</1>', 'en', null, false],
            'markup' => ['Sepete Ekle', '<b>Add</b> to Cart', 'en', 'Add to Cart', false],
        ];
    }

    #[DataProvider('acceptedLines')]
    public function test_a_new_line_is_checked_by_the_rules_of_the_language_file(string $source, string $value, string $locale, ?string $builtIn, bool $accepted): void
    {
        $this->assertSame($accepted, TextOverrides::problems($source, $value, $locale, $builtIn) === []);
    }

    public function test_every_built_in_english_line_passes_the_panels_own_check(): void
    {
        $english = json_decode((string) file_get_contents(lang_path('en.json')), true);
        $refused = [];

        foreach ($english as $source => $line) {
            /* The panel checks what is typed, not the shipped line: here the shipped line stands in for a typed one that differs by nothing. */
            if (TextOverrides::problems((string) $source, (string) $line, 'en', (string) $line) !== []) {
                $refused[] = $source;
            }
        }

        $this->assertSame([], $refused);
    }

    public function test_a_broken_counted_sentence_is_refused_with_a_message_and_a_good_one_is_shown_on_the_site(): void
    {
        $hash = TextOverrides::hash(self::PLURAL);

        $this->listed(self::PLURAL)
            ->assertSee('Sayıya göre değişen cümle')
            ->set('data.t.'.$hash, '{1} :count item [0,*] :count items')
            ->call('save')
            ->assertHasErrors(['data.t.'.$hash]);

        $this->assertDatabaseCount('text_overrides', 0);

        $this->listed(self::PLURAL)
            ->set('data.t.'.$hash, '{1} :count item|[0,*] :count items')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('1 item', trans_choice(self::PLURAL, 1, ['count' => 1], 'en'));
        $this->assertSame('3 items', trans_choice(self::PLURAL, 3, ['count' => 3], 'en'));
        $this->assertSame('3 ürün', trans_choice(self::PLURAL, 3, ['count' => 3], 'tr'));
    }

    public function test_a_line_that_leaves_a_turkish_ending_out_does_not_stop_the_save_of_its_neighbour(): void
    {
        $ending = ':date:suffix teslim';
        $other = 'Yarın, :date:suffix teslim';

        $page = Livewire::test(SettingsTranslations::class)
            ->set('data.language', 'en')
            ->set('data.show', 'all')
            ->set('data.search', ':suffix teslim')
            ->assertFormFieldExists('t.'.TextOverrides::hash($ending))
            ->assertFormFieldExists('t.'.TextOverrides::hash($other));

        $page->set('data.t.'.TextOverrides::hash($other), 'Arrives tomorrow, :date')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('text_overrides', ['locale' => 'en', 'source' => $other, 'value' => 'Arrives tomorrow, :date']);
        $this->assertDatabaseMissing('text_overrides', ['source' => $ending]);
    }

    public function test_a_change_shows_in_that_language_only_and_an_emptied_field_brings_the_built_in_line_back(): void
    {
        $source = 'Yazmadan Önce';
        $hash = TextOverrides::hash($source);

        $this->listed($source)->set('data.t.'.$hash, 'Read This First')->call('save')->assertHasNoErrors();

        $this->get('/en/contact/')->assertSee('Read This First')->assertDontSee('Before You Write');
        $this->get('/iletisim/')->assertSee('Yazmadan Önce')->assertDontSee('Read This First');

        $this->listed($source)
            ->assertSee('Panelde değiştirildi')
            ->assertSee('Yerleşik çeviri: Before You Write')
            ->set('data.t.'.$hash, '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertFormSet(['t' => [$hash => 'Before You Write']]);

        $this->assertDatabaseCount('text_overrides', 0);
        $this->get('/en/contact/')->assertSee('Before You Write');
    }

    public function test_one_changed_line_is_listed_as_changed_and_restored_with_its_button(): void
    {
        $source = 'Yazmadan Önce';
        $this->override($source, 'Read This First');

        $this->get(SettingsTranslations::getUrl())->assertOk();

        $page = Livewire::test(SettingsTranslations::class)->set('data.language', 'en')->set('data.show', 'changed');

        $page->assertFormFieldExists('t.'.TextOverrides::hash($source))->assertFormSet(['t' => [TextOverrides::hash($source) => 'Read This First']]);
        $this->assertCount(1, $page->get('loaded'));

        $page->callAction(TestAction::make('restore')->schemaComponent('t.'.TextOverrides::hash($source)))
            ->assertFormSet(['t' => [TextOverrides::hash($source) => 'Before You Write']]);

        $this->assertDatabaseCount('text_overrides', 0);
        $this->assertSame('Before You Write', __($source, [], 'en'));
    }

    public function test_a_save_writes_only_the_fields_that_were_edited(): void
    {
        $first = 'Yazmadan Önce';
        $second = 'Siparişim Nerede?';

        $mine = Livewire::test(SettingsPageTexts::class)->set('data.page', 'pages.content.contact');

        /* Somebody else saves another sentence of the same page while this screen is open. */
        Livewire::test(SettingsPageTexts::class)
            ->set('data.page', 'pages.content.contact')
            ->set('data.en.'.TextOverrides::hash($second), 'Where Is It?')
            ->call('save')
            ->assertHasNoErrors();

        $mine->set('data.en.'.TextOverrides::hash($first), 'Read This First')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('text_overrides', ['locale' => 'en', 'source' => $second, 'value' => 'Where Is It?']);
        $this->assertDatabaseHas('text_overrides', ['locale' => 'en', 'source' => $first, 'value' => 'Read This First']);
    }

    public function test_the_english_of_a_sentence_stays_when_its_turkish_is_rewritten_in_either_order(): void
    {
        $first = 'Yazmadan Önce';
        $second = 'Siparişim Nerede?';

        /* Turkish first, English after. */
        Livewire::test(SettingsPageTexts::class)->set('data.page', 'pages.content.contact')->set('data.tr.'.TextOverrides::hash($first), 'Bize Yazmadan Önce')->call('save')->assertHasNoErrors();
        $this->get('/en/contact/')->assertSee('Before You Write');
        Livewire::test(SettingsPageTexts::class)->set('data.page', 'pages.content.contact')->set('data.en.'.TextOverrides::hash($first), 'Read This First')->call('save')->assertHasNoErrors();

        /* English first, Turkish after. */
        Livewire::test(SettingsPageTexts::class)->set('data.page', 'pages.content.contact')->set('data.en.'.TextOverrides::hash($second), 'Where Is It?')->call('save')->assertHasNoErrors();
        Livewire::test(SettingsPageTexts::class)->set('data.page', 'pages.content.contact')->set('data.tr.'.TextOverrides::hash($second), 'Kargom Nerede?')->call('save')->assertHasNoErrors();

        $this->get('/iletisim/')->assertSee('Bize Yazmadan Önce')->assertSee('Kargom Nerede?');
        $this->get('/en/contact/')->assertSee('Read This First')->assertSee('Where Is It?')->assertDontSee('Kargom Nerede?');

        /* Ayarlar › Çeviriler keeps listing the sentence under the template's Turkish and tells what the site says now. */
        app()->setLocale('tr'); // the English page above left the test's application in English; the panel is read in Turkish
        $this->listed($first)->assertFormSet(['t' => [TextOverrides::hash($first) => 'Read This First']])->assertSee('Sitede Türkçesi: Bize Yazmadan Önce');

        /* A language without a line of its own shows the Turkish the site shows. */
        $this->assertSame('Bize Yazmadan Önce', __($first, [], 'es'));
    }

    public function test_records_that_change_nothing_are_listed_and_removed_together(): void
    {
        $gone = $this->override('Kodda artık olmayan bir cümle', 'A sentence the site no longer has');
        $same = $this->override('Yazmadan Önce', 'Before You Write');
        $live = $this->override('Siparişim Nerede?', 'Where Is It?');

        Livewire::test(SettingsTranslations::class)
            ->assertSee('Kullanılmayan Kayıtlar')
            ->assertSee('Kodda artık olmayan bir cümle')
            ->call('prune');

        $this->assertModelMissing($gone);
        $this->assertModelMissing($same);
        $this->assertModelExists($live);

        Livewire::test(SettingsTranslations::class)->assertDontSee('Kullanılmayan Kayıtlar');
    }

    public function test_a_text_typed_in_the_settings_is_offered_until_it_has_a_line_even_one_that_reads_the_same(): void
    {
        Setting::put('popular_searches', ['Sedir', 'Okaliptüs Buharı', 'Palo Santo']);
        ShopSettings::forget();
        ShopSettings::apply();

        $page = Livewire::test(SettingsTranslations::class)->assertFormSet(['language' => 'en', 'show' => 'missing']);

        $page->assertFormFieldExists('t.'.TextOverrides::hash('Okaliptüs Buharı'))
            ->assertFormFieldExists('t.'.TextOverrides::hash('Palo Santo'))
            ->assertFormFieldDoesNotExist('t.'.TextOverrides::hash('Sedir'))
            ->set('data.t.'.TextOverrides::hash('Okaliptüs Buharı'), 'Eucalyptus Steam')
            ->set('data.t.'.TextOverrides::hash('Palo Santo'), 'Palo Santo')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Eucalyptus Steam', __('Okaliptüs Buharı', [], 'en'));
        $this->assertDatabaseHas('text_overrides', ['locale' => 'en', 'source' => 'Palo Santo', 'value' => 'Palo Santo']);

        /* Nothing is left to translate: the list opens on every sentence, 25 at a time. */
        $page = Livewire::test(SettingsTranslations::class)->assertFormSet(['show' => 'all']);
        $this->assertCount(25, $page->get('loaded'));
    }

    public function test_the_scripts_and_the_search_index_get_the_change_at_once(): void
    {
        $this->assertStringNotContainsString('id="text-overrides"', (string) $this->get('/en/contact/')->getContent());

        $this->override('Bağlantı kopyalandı.', 'Copied <the> link & more');
        $this->override('Yazmadan Önce', 'Read This First');

        $english = (string) $this->get('/en/contact/')->getContent();
        $this->assertSame(1, preg_match('/<script type="application\/json" id="text-overrides">(.*?)<\/script>/s', $english, $data));
        $this->assertSame(['Bağlantı kopyalandı.' => 'Copied <the> link & more'], json_decode($data[1], true));
        $this->assertStringNotContainsString('<the>', $data[1]);
        $this->assertStringNotContainsString('id="text-overrides"', (string) $this->get('/iletisim/')->getContent());

        app()->setLocale('en');
        $this->assertSame('Recent Searches', app()->make(SearchIndex::class)->build()['text']['recent']);
        $this->override('Son Aramalar', 'Your Last Searches');
        $this->assertSame('Your Last Searches', app()->make(SearchIndex::class)->build()['text']['recent']);
    }

    public function test_a_customer_language_lists_the_customers_sentences_and_is_complete_without_the_panels(): void
    {
        $panelOnly = 'Satış Kuralları Ayarları';
        $storefront = 'Sepete Ekle';

        $this->listed($panelOnly)->assertFormFieldExists('t.'.TextOverrides::hash($panelOnly));
        $this->listed($panelOnly, 'de')->assertFormFieldDoesNotExist('t.'.TextOverrides::hash($panelOnly))->assertSee('Bu süzgeçte cümle yok.');

        $this->listed($storefront, 'de')->assertSet('data.t.'.TextOverrides::hash($storefront), 'In den Warenkorb');

        foreach (['de', 'nl', 'fr'] as $language) {
            $page = Livewire::test(SettingsTranslations::class)->set('data.language', $language)->set('data.show', 'missing')->assertSee('Bu dilde çevrilmemiş cümle kalmadı.');
            $this->assertSame([], $page->get('loaded'));
        }

        /* A line the panel changed stays listed, and is undone there, even when the sentence is the panel's own. */
        $this->override($panelOnly, 'Verkaufsregeln', 'de');

        $this->listed($panelOnly, 'de')->assertFormSet(['t' => [TextOverrides::hash($panelOnly) => 'Verkaufsregeln']])->assertSee('Panelde değiştirildi');
    }

    public function test_the_selects_that_show_counts_are_drawn_anew_when_the_language_changes(): void
    {
        /* A drawn select keeps its label; the key of “Göster” and “Sayfa” follows their counts. */
        $keys = function (Testable $page): array {
            preg_match('/\bshow\.([0-9a-f]{12})\./', $page->html(), $show);
            preg_match('/\bpage\.([0-9a-f]{12})\./', $page->html(), $list);

            return [$show[1] ?? null, $list[1] ?? null];
        };

        $english = $keys(Livewire::test(SettingsTranslations::class)->set('data.language', 'en')->set('data.show', 'all'));
        $german = $keys(Livewire::test(SettingsTranslations::class)->set('data.language', 'en')->set('data.show', 'all')->set('data.language', 'de'));

        $this->assertNotNull($english[0]);
        $this->assertNotNull($english[1]);
        $this->assertNotSame($english[0], $german[0]);
        $this->assertNotSame($english[1], $german[1]);
        $this->assertSame($english, $keys(Livewire::test(SettingsTranslations::class)->set('data.language', 'en')->set('data.show', 'all')));
    }

    public function test_page_sentences_are_read_with_their_real_characters_and_counted_ones_are_listed(): void
    {
        $member = TextOverrides::sentences('components.member-card');

        $this->assertNotEmpty(array_filter($member, fn (string $sentence): bool => str_contains($sentence, "10\u{00A0}TL")));
        $this->assertEmpty(array_filter($member, fn (string $sentence): bool => str_contains($sentence, 'u{00A0}')));
        $this->assertContains(self::PLURAL, TextOverrides::sentences('components.facets.toolbar'));
    }
}
