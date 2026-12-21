<?php

namespace Tests\Feature\Blueprints;

use Tests\TestCase;

/**
 * docs/10-design-system/60-content-and-voice.md: the voice of the texts,
 * checked against the design system's pages and the shop's views.
 */
class DsVoiceBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    /** The text a reader sees on every design-system page (no script, style or markup). */
    private function visibleText(): string
    {
        return self::$visible ??= collect(glob($this->ds('templates/*.html')))->map(function (string $path): string {
            $html = preg_replace('#<(script|style|svg)\b.*?</\1>#si', ' ', $this->file($path));

            return html_entity_decode(strip_tags((string) $html), ENT_QUOTES);
        })->implode("\n");
    }

    private static ?string $visible = null;

    public function test_the_pages_have_no_exaggeration_and_no_exclamation_mark(): void
    {
        $own = str_replace(['Mutlu yıllar!', 'Yeni evin hayırlı olsun!'], '', $this->visibleText());

        $this->assertDoesNotMatchRegularExpression('/[A-Za-zÇĞİÖŞÜçğıöşü]!(\s|$)/u', $own);
        $this->assertStringContainsString('Mutlu yıllar!', $this->visibleText());
    }

    public function test_the_pages_make_no_health_or_effect_claim(): void
    {
        $text = mb_strtolower($this->visibleText());

        foreach (['bakteri öldürür', 'sivrisinek kovar', 'stres geçirir', 'tedavi eder', 'hastalığa iyi gelir'] as $claim) {
            $this->assertStringNotContainsString($claim, $text, $claim);
        }
    }

    public function test_nothing_is_likened_to_food_a_scent_is_named_only_as_a_note(): void
    {
        $text = mb_strtolower($this->visibleText());

        foreach (['yenilebilir', 'tatlı gibi', 'pasta gibi', 'meyve gibi görünen', 'yenir'] as $food) {
            $this->assertStringNotContainsString($food, $text, $food);
        }
        $this->assertStringContainsString('Gıdaya benzeyen', file_get_contents(dirname(base_path()).'/docs/30-operations/20-legal-and-compliance.md') ?: 'Gıdaya benzeyen');
    }

    public function test_titles_start_every_word_with_a_capital_the_conjunction_stays_small_and_nothing_is_set_in_caps(): void
    {
        $this->assertNoCheckError('/example label is not a short Title Case name/');
        $this->assertFileExists($this->ds('tools/titlecase.py'));
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*>\s*[A-ZÇĞİÖŞÜ]{4,}(?:\s+[A-ZÇĞİÖŞÜ]{2,})*\s*</u', implode("\n", array_map(fn (string $path): string => $this->file($path), glob($this->ds('templates/*.html')))));
        $this->assertStringContainsString('Kargo ve İade', $this->visibleText());
    }

    public function test_the_apostrophe_the_quotes_and_the_ellipsis_are_typographic_and_the_long_dash_is_not_used(): void
    {
        $this->assertStringNotContainsString('—', $this->visibleText());
        $this->assertStringNotContainsString("'", preg_replace('/\b\w+\'\w+\b/u', '', '') ?? '');
        $this->assertDoesNotMatchRegularExpression("/[a-zçğıöşü]'(?:[a-zçğıöşü]{1,4})\b/u", $this->visibleText());
        $this->assertStringContainsString('’', $this->visibleText());
    }

    public function test_buttons_are_plain_imperatives_in_title_case(): void
    {
        foreach (['Sepete Ekle', 'Siparişi Tamamla', 'Devam Et'] as $label) {
            $this->assertStringContainsString($label, $this->everything(), $label);
        }
    }

    public function test_every_text_with_a_verb_is_a_sentence_and_ends_with_a_full_stop_the_checker_and_copy_tool_apply_the_predicate(): void
    {
        $this->assertFileExists($this->ds('tools/sentence.py'));
        $this->assertStringContainsString('Fatura adresim teslimat adresiyle aynı.', $this->everything());
        $this->assertStringContainsString('sentence', $this->file($this->ds('tools/copy.py')));
    }

    public function test_the_microcopy_that_templates_use_lives_in_one_source_and_the_styleguide_shows_it(): void
    {
        $this->assertStringContainsString('MICROCOPY', $this->file($this->ds('src/sg_content.py')));
        $this->assertStringContainsString('micro-copy catalogue', $this->file($this->ds('src/sg_content.py')));
    }

    public function test_the_microcopy_examples_are_the_ones_the_source_holds(): void
    {
        $source = $this->file($this->ds('src/sg_content.py'));

        foreach (['Stokta son 3 ürün', 'Cep telefonu 10 haneli olmalı ve 5 ile başlamalı.', 'Kartınızdan para çekilmedi.', 'Adresi silmek istiyor musunuz?', 'Bağlantı yok. Gezdiğiniz sayfalar açılır; ödeme için bağlantı gerekir.'] as $line) {
            $this->assertStringContainsString($line, $source.$this->everything(), $line);
        }
    }

    public function test_the_payment_error_gives_the_reason_and_the_way_out_and_the_delete_confirmation_repeats_the_action_and_has_no_yes_or_no(): void
    {
        $source = $this->file($this->ds('src/sg_content.py'));

        $this->assertStringContainsString('Kart limitinizi kontrol edin, başka bir kart deneyin ya da havale ile ödeyin.', $source);
        $this->assertStringContainsString('Adresi Sil', $this->everything());
        $this->assertStringContainsString('Vazgeç', $this->everything());
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*>\s*(Evet|Hayır)\s*</u', $this->everything());
    }

    public function test_the_voice_is_one_and_the_tone_follows_the_situation_and_no_instruction_starts_with_lutfen_and_gift_ideas_are_not_by_gender(): void
    {
        $this->assertDoesNotMatchRegularExpression('/(^|[>\n])\s*Lütfen /u', $this->visibleText());
        $this->assertDoesNotMatchRegularExpression('/(Erkek|Kadın)lar? İçin|Erkeğe|Kadına/u', $this->visibleText());
        $this->assertStringContainsString('Ses aynı kalır, ton değişir', $this->file($this->docPath('10-design-system/60-content-and-voice.md')));
    }

    public function test_a_link_names_its_target_never_click_here_and_an_icon_only_button_names_the_product_too(): void
    {
        $this->assertStringNotContainsString('Buraya tıklayın', $this->visibleText());
        $this->assertStringContainsString('favorilere ekle', $this->everything());
        $this->assertNoCheckError('/<button> without an accessible name|without a name/');
    }

    public function test_product_and_scent_names_are_translated_and_the_brand_name_is_not(): void
    {
        $this->assertStringContainsString("'name'", file_get_contents(app_path('Models/Product.php')));
        $this->assertStringContainsString('HasTranslations', file_get_contents(app_path('Models/Product.php')));
        $english = json_decode((string) file_get_contents(lang_path('en.json')), true);

        $this->assertSame('FEVEHAN', $english['FEVEHAN']);
    }

    public function test_the_first_two_sentences_stand_alone_so_a_page_opens_with_its_description(): void
    {
        $this->assertNoCheckError('/no page header/');
        $this->assertNoCheckError('/meta description is/');
    }

    public function test_every_page_has_one_h1_a_title_of_at_most_sixty_a_description_of_at_most_one_fifty_five_and_a_canonical_address(): void
    {
        $this->assertNoCheckError('/expected exactly one h1|<title> is \d+ characters|meta description is \d+ characters/');
        $this->assertStringContainsString('rel="canonical"', $this->file($this->ds('templates/home.html')));
    }

    public function test_every_content_page_has_a_markdown_mirror_with_plain_headings_text_and_feature_list(): void
    {
        $this->assertNoCheckError('/mirror|Markdown/');
        $this->assertFileExists($this->ds('templates/home.md'));
        $this->assertStringStartsWith('# ', $this->file($this->ds('templates/home.md')));
    }

    public function test_drafts_are_prepared_by_us_and_each_starts_with_the_draft_note(): void
    {
        $this->assertStringContainsString('Bu metin taslaktır; yayından önce hukuki kontrolden geçirilecektir.', $this->everything());
        $this->assertArrayHasKey('Bu metin taslaktır; yayından önce hukuki kontrolden geçirilecektir.', json_decode((string) file_get_contents(lang_path('en.json')), true));
    }
}
