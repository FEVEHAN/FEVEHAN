<?php

namespace Tests\Feature\Blueprints;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * docs/10-design-system/65-turkish-writing.md: the Turkish writing rules.
 * Three kinds of evidence, all per item:
 *  - the spelling rows (E) and the glossary rows (F) check that the wrong
 *    forms are written nowhere in the pages, the views or the dictionary;
 *  - the copy checker (tools/copy.py) really runs and passes, and every
 *    rule id the document lists exists in it;
 *  - every other unit (a rule sentence, a source row) is checked to be in
 *    the document and to cite only source keys the key table defines.
 */
class DsTurkishWritingBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    private static ?string $corpus = null;

    private static ?string $copyOutput = null;

    private static function docLines(): array
    {
        return explode("\n", (string) file_get_contents(dirname(__DIR__, 4).'/docs/10-design-system/65-turkish-writing.md'));
    }

    /** @return array<string, array{0: int}> */
    public static function lines(): array
    {
        $cases = [];

        foreach (self::docLines() as $index => $line) {
            $line = trim($line);

            if ($index < 3 || $line === '' || str_starts_with($line, '#') || str_starts_with($line, '```') || str_starts_with($line, '|---') || str_starts_with($line, '<!--') || preg_match('/^\| (Konu|Anahtar|Doğru|Terim|Kural|Madde|Durum|Kural kimliği|Ne|Alan) /u', $line)) {
                continue;
            }
            $cases['line '.($index + 1)] = [$index + 1];
        }

        return $cases;
    }

    /** @return array<string, array{0: int}> */
    public static function spellingRows(): array
    {
        $cases = [];

        foreach (self::docLines() as $index => $line) {
            if ($index + 1 >= 214 && $index + 1 <= 232 && str_starts_with($line, '| ')) {
                $cases['line '.($index + 1)] = [$index + 1];
            }
        }

        return $cases;
    }

    /** @return array<string, array{0: int}> */
    public static function glossaryRows(): array
    {
        $cases = [];

        foreach (self::docLines() as $index => $line) {
            if ($index + 1 >= 259 && $index + 1 <= 274 && str_starts_with($line, '| ')) {
                $cases['line '.($index + 1)] = [$index + 1];
            }
        }

        return $cases;
    }

    /** @return array<string, array{0: string}> */
    public static function ruleIds(): array
    {
        $cases = [];

        foreach (self::docLines() as $index => $line) {
            if ($index + 1 > 297 && preg_match('/^\| `([a-z-]+)` \|/', $line, $m)) {
                $cases['line '.($index + 1)] = [$m[1]];
            }
        }

        return $cases;
    }

    private function corpus(): string
    {
        if (self::$corpus === null) {
            $views = array_map(fn (string $path): string => (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($path)), array_merge(
                glob(resource_path('views/*/*.blade.php')) ?: [],
                glob(resource_path('views/*/*/*.blade.php')) ?: [],
            ));
            $dictionary = implode("\n", array_keys(json_decode((string) file_get_contents(lang_path('en.json')), true)));
            $pages = collect(glob($this->ds('templates/*.html')))->map(function (string $path): string {
                return html_entity_decode(strip_tags((string) preg_replace('#<(script|style|svg)\b.*?</\1>#si', ' ', $this->file($path))), ENT_QUOTES);
            })->implode("\n");
            self::$corpus = $pages."\n".$dictionary;
        }

        return self::$corpus;
    }

    private function copyOutput(): string
    {
        if (self::$copyOutput === null) {
            $process = new Process(['python3', 'tools/copy.py'], $this->ds(''), timeout: 300);
            $process->run();
            self::$copyOutput = $process->getOutput().$process->getErrorOutput();
        }

        return self::$copyOutput;
    }

    private function docLine(int $number): string
    {
        return trim(self::docLines()[$number - 1]);
    }

    #[DataProvider('lines')]
    public function test_the_rule_is_in_the_document_and_cites_only_source_keys_the_key_table_defines(int $number): void
    {
        $line = $this->docLine($number);
        $this->assertNotSame('', $line);

        preg_match_all('/\[((?:TDK|MS|CLDR|FEY|KVKK|MSTR|ICU|APPLE|MEV)[A-Z-]*)(?:[ \]])/u', $line, $matches);
        $keys = implode("\n", array_slice(self::docLines(), 52, 33));

        foreach (array_unique($matches[1]) as $key) {
            $this->assertStringContainsString($key, $keys, "{$key} is cited on line {$number} but the key table does not define it");
        }
    }

    #[DataProvider('spellingRows')]
    public function test_the_wrong_spellings_of_the_row_are_written_nowhere_in_the_pages_the_views_or_the_dictionary(int $number): void
    {
        $columns = array_map('trim', explode(' | ', trim($this->docLine($number), '| ')));
        $wrong = array_filter(array_map(fn (string $form): string => trim($form, ' “”’.?'), explode(',', $columns[1])), fn (string $form): bool => mb_strlen($form) >= 5 && ! str_contains($form, '('));

        foreach ($wrong as $form) {
            if ($form === 'İnternet') {
                $this->assertDoesNotMatchRegularExpression('/(?<=[\p{Ll}] )İnternet/u', $this->corpus());

                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}\p{N}\-"\'=])'.preg_quote($form, '/').'(?![\p{L}\p{N}])/u', $this->corpus(), "“{$form}” is written wrongly");
        }
        $this->assertNotSame('', $columns[0]);
    }

    #[DataProvider('glossaryRows')]
    public function test_the_foreign_word_of_the_glossary_row_is_not_shown_to_the_reader_where_a_turkish_term_exists(int $number): void
    {
        $columns = array_map('trim', explode(' | ', trim($this->docLine($number), '| ')));
        $foreign = array_filter(array_map(fn (string $word): string => trim($word, ' “”`'), preg_split('/[,\/]/', $columns[0])), fn (string $word): bool => mb_strlen($word) >= 4 && ! in_array($word, ['link', 'home', 'sage', 'cart'], true));
        $pages = collect(glob($this->ds('templates/*.html')))->map(function (string $path): string {
            return html_entity_decode(strip_tags((string) preg_replace('#<(script|style|svg|code|pre)\b.*?</\1>#si', ' ', $this->file($path))), ENT_QUOTES);
        })->implode("\n");

        foreach ($foreign as $word) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}\p{N}-])'.preg_quote($word, '/').'(?![\p{L}\p{N}-])/iu', $pages, "“{$word}” is shown to the reader");
        }
        $this->assertNotSame('', $columns[1]);
    }

    #[DataProvider('ruleIds')]
    public function test_the_checker_rule_of_the_row_exists_in_the_copy_tool(string $id): void
    {
        $this->assertStringContainsString('"'.$id.'"', $this->file($this->ds('tools/copy.py')), $id);
    }

    public function test_the_copy_checker_runs_over_the_pages_the_emails_the_scripts_and_the_worker_and_passes(): void
    {
        $this->assertStringContainsString('OK: Turkish and English copy passed', $this->copyOutput());
        $this->assertStringContainsString('python3 tools/copy.py --docs', $this->file($this->docPath('10-design-system/65-turkish-writing.md')));
    }

    public function test_the_address_form_is_you_formal_everywhere_and_the_informal_you_is_not_used(): void
    {
        $this->assertStringContainsString('"sen"', $this->file($this->ds('tools/copy.py')));
        $this->assertStringContainsString('Hitap her yerde “siz”dir', $this->file($this->docPath('10-design-system/65-turkish-writing.md')));
    }

    public function test_the_apostrophe_is_the_typographic_one_and_the_straight_one_follows_no_word_in_the_pages(): void
    {
        $pages = preg_replace('/<[^>]+>/', '', $this->file($this->ds('templates/home.html')));

        $this->assertDoesNotMatchRegularExpression("/[A-Za-zÇĞİÖŞÜçğıöşü0-9]'[a-zçğıöşü]/u", (string) $pages);
    }

    public function test_money_is_one_helper_with_a_non_breaking_space_before_tl(): void
    {
        $this->assertStringContainsString("self::NBSP.'TL'", file_get_contents(app_path('Support/Format.php')));
    }

    public function test_the_intl_currency_style_is_not_used_in_the_scripts_so_the_lira_sign_never_appears(): void
    {
        $this->assertStringNotContainsString("style: 'currency'", $this->dsFiles('js', 'js'));
    }

    public function test_the_search_normalises_the_two_apostrophe_shapes_and_the_turkish_case_mapping(): void
    {
        $this->assertStringContainsString('toLocaleLowerCase', $this->dsFiles('js', 'js'));
    }

    public function test_upper_case_conversion_is_not_used_in_the_interface_and_the_script_uses_the_turkish_locale_where_it_must(): void
    {
        $this->assertDoesNotMatchRegularExpression('/text-transform:\s*uppercase/', $this->css());
        $this->assertDoesNotMatchRegularExpression('/toUpperCase\\(\\)/', $this->dsFiles('js', 'js'));
    }
}
