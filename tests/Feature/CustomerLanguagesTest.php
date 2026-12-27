<?php

namespace Tests\Feature;

use App\Domain\Catalog\FilterPath;
use App\Domain\Content\SiteSentences;
use App\Domain\Content\TextOverrides;
use App\Enums\GiftOccasion;
use App\Enums\ProductType;
use App\Enums\SortOption;
use App\Mail\Support\PlainText;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * German, Dutch and French are customer languages: the storefront, the
 * account, e-mails and printed documents are read in them, the panel is
 * not. Each ships as lang/<code>.json and is complete when it has a line
 * for every sentence a customer can meet (SiteSentences); each line keeps
 * what the English line carries, and the words of a filter address read
 * back to the filter they were written from.
 */
class CustomerLanguagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        return ['German' => ['de'], 'Dutch' => ['nl'], 'French' => ['fr']];
    }

    /** @return array<string, string> */
    private function lines(string $locale): array
    {
        return json_decode(File::get(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_customers_sentences_are_read_from_the_shops_code_and_leave_the_panels_out(): void
    {
        $sentences = SiteSentences::all();

        $this->assertContains('Sepete Ekle', $sentences);
        $this->assertContains("Her 10\u{00A0}TL’ye :rate puan.", $sentences, 'A sentence the code spells with an escape is read with its real characters.');
        $this->assertContains('Bakım@status', $sentences, 'A context-marked line belongs when its plain sentence does.');
        $this->assertNotContains('Satış Kuralları Ayarları', $sentences, 'A sentence only the panel writes is not a customer sentence.');
        $this->assertSame([], array_diff($sentences, array_keys($this->lines('en'))));
        $this->assertGreaterThan(6000, count($sentences));
    }

    #[DataProvider('languages')]
    public function test_every_customer_sentence_has_its_line(string $locale): void
    {
        $lines = $this->lines($locale);
        $missing = array_values(array_filter(SiteSentences::all(), fn (string $sentence): bool => trim((string) ($lines[$sentence] ?? '')) === ''));

        $this->assertSame([], $missing);
    }

    #[DataProvider('languages')]
    public function test_every_line_keeps_the_placeholders_tags_and_counted_forms_of_the_english_line(string $locale): void
    {
        $english = $this->lines('en');
        $broken = [];

        foreach ($this->lines($locale) as $turkish => $line) {
            $reference = $english[$turkish] ?? $turkish;

            foreach (['placeholders' => '/:[a-z_]+\d*/', 'tags' => '/<\/?\d+\/?>/', 'conditions' => '/(?:^|\|)\s*(\{\d+\}|\[\d+,(?:\d+|\*)\])/'] as $what => $pattern) {
                preg_match_all($pattern, (string) $reference, $wanted);
                preg_match_all($pattern, (string) $line, $found);

                $wanted = $what === 'placeholders' ? array_values(array_unique($wanted[0])) : array_map(trim(...), $wanted[0]);
                $found = $what === 'placeholders' ? array_values(array_unique($found[0])) : array_map(trim(...), $found[0]);
                sort($wanted);
                sort($found);

                if ($wanted !== $found) {
                    $broken[] = "“{$turkish}”: {$what} ".implode(' ', $found).' ≠ '.implode(' ', $wanted);
                }
            }

            if (substr_count((string) $reference, '|') !== substr_count((string) $line, '|')) {
                $broken[] = "“{$turkish}”: the number of counted forms differs.";
            }
        }

        $this->assertSame([], $broken);
    }

    #[DataProvider('languages')]
    public function test_the_places_of_a_set_and_the_stars_are_named_in_the_language(string $locale): void
    {
        $lines = $this->lines($locale);
        $html = Locales::in($locale, fn (): string => Blade::render('<x-box-slots :items="[]" :size="5" /><x-star-input legend="Stars" />'));

        foreach (['1. Ürün', '2. Ürün', '3. Ürün', '1 yıldız', '2 yıldız', '3 yıldız', '4 yıldız', '5 yıldız'] as $sentence) {
            $this->assertStringContainsString('>'.e($lines[$sentence]).'<', $html);
        }

        $this->assertStringContainsString('>'.e(str_replace(':place', '5', $lines[':place. Ürün'])).'<', $html, 'A set with more places than the written ones names the rest by number.');
        $this->assertStringNotContainsString('Ürün', $html);
        $this->assertStringNotContainsString('yıldız', $html);
    }

    public function test_no_customer_code_puts_a_sentence_together_from_a_value(): void
    {
        /* __($place.'. Ürün') has no line to be found by: the sentence is written out, or takes the value as a placeholder. */
        $composed = [];

        foreach ([resource_path('views'), app_path()] as $root) {
            foreach (File::allFiles($root) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());

                if (str_contains($path, '/views/filament/') || str_contains($path, '/app/Filament/') || $file->getExtension() !== 'php') {
                    continue;
                }

                if (preg_match_all('/(?<![\w>$])(?:__|trans|trans_choice)\(\s*\$[\w\[\]\'">-]*\s*\.\s*[\'"][^\'"]*[\'"]\s*[,)]/', $file->getContents(), $found) > 0) {
                    $composed[$file->getRelativePathname()] = $found[0];
                }
            }
        }

        $this->assertSame([], $composed);
    }

    public function test_a_label_and_its_value_take_the_colon_of_the_language(): void
    {
        $this->assertSame('Sipariş Numarası: ORD-1', labelled(__('Sipariş Numarası'), 'ORD-1'));
        $this->assertSame('Bestellnummer: ORD-1', Locales::in('de', fn (): string => labelled(__('Sipariş Numarası'), 'ORD-1')));
        $this->assertSame("Numéro de commande\u{00A0}: ORD-1", Locales::in('fr', fn (): string => labelled(__('Sipariş Numarası'), 'ORD-1')), 'French puts a no-break space before the colon.');
        $this->assertSame(':value: :label', labelled(':value', ':label'), 'A value that reads like a placeholder stays as it was written.');

        /* The plain-text part of an e-mail reads a table row the same way. */
        $row = '<table><tr><td>Sous-total</td><td>890,00 TRY</td></tr></table>';

        $this->assertSame('Sous-total: 890,00 TRY', trim(PlainText::fromHtml($row)));
        $this->assertSame("Sous-total\u{00A0}: 890,00 TRY", Locales::in('fr', fn (): string => trim(PlainText::fromHtml($row))));
    }

    public function test_no_customer_view_writes_the_colon_after_a_label_by_hand(): void
    {
        /* {{ __('Tarih') }}: {{ $date }} reads "Date: …" in French; labelled() asks the language. */
        $written = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_contains(str_replace('\\', '/', $file->getPathname()), '/views/filament/')) {
                continue;
            }

            if (preg_match_all('/\{\{\s*(?:__|__ctx|trans)\((?:[^{}]|\{[^{}]*\})*?\)\s*\}\}:(?=\s|<)/', $file->getContents(), $found) > 0) {
                $written[$file->getRelativePathname()] = $found[0];
            }
        }

        $this->assertSame([], $written);
    }

    public function test_the_sentences_of_the_scripts_are_read_again_after_a_new_build(): void
    {
        /* A list kept from before a deploy does not know the sentences the new scripts print. */
        Cache::forever('text-overrides-scripts', ['stamp' => 'before-the-deploy', 'printed' => [], 'lines' => []]);

        $this->assertSame(":label\u{00A0}: :value", TextOverrides::scriptLines('fr')[':label: :value'] ?? null);
        $this->assertNotSame('before-the-deploy', Cache::get('text-overrides-scripts')['stamp']);
    }

    #[DataProvider('languages')]
    public function test_the_address_maps_and_the_validation_lines_come_with_the_language(string $locale): void
    {
        $paths = require lang_path($locale.'/paths.php');
        $validation = require lang_path($locale.'/validation.php');
        $turkish = require lang_path('tr/validation.php');

        $this->assertNotEmpty($paths);
        $this->assertSame([], array_filter($paths, fn (mixed $word): bool => ! is_string($word) || preg_match('/^(?:[a-z0-9]+(?:-[a-z0-9]+)*|\{[a-z_]+\??\})(?:\/(?:[a-z0-9]+(?:-[a-z0-9]+)*|\{[a-z_]+\??\}))*$/', $word) !== 1), 'An address word is a-z, 0-9 and hyphens; a whole path may name its parameters.');
        $this->assertSame(array_keys($turkish), array_keys($validation));
        $this->assertSame(array_keys($turkish['attributes'] ?? []), array_keys($validation['attributes'] ?? []));

        /* Two pages never share an address: the language has as many distinct addresses as English. */
        $addresses = fn (string $code): array => array_values(array_unique(array_map(
            fn (LaravelRoute $route): string => implode('|', $route->methods()).' '.substr($route->uri(), strlen($code)),
            array_filter(Route::getRoutes()->getRoutes(), fn (LaravelRoute $route): bool => str_starts_with((string) $route->getName(), $code.'.')),
        )));

        $this->assertCount(count($addresses('en')), $addresses($locale));
    }

    #[DataProvider('languages')]
    public function test_the_words_of_a_filter_address_read_back_to_the_same_filter(string $locale): void
    {
        Locales::in($locale, function (): void {
            $types = array_map(fn (ProductType $type): string => $type->value, ProductType::cases());
            $occasions = array_map(fn (GiftOccasion $occasion): string => $occasion->value, GiftOccasion::cases());

            foreach (SortOption::cases() as $sort) {
                $state = ['type' => $types, 'room' => ['small', 'medium', 'large'], 'burn' => ['short', 'medium', 'long'], 'occasion' => $occasions, 'min' => 500, 'max' => 1500, 'in_stock' => true, 'sort' => $sort, 'page' => 3];
                $segments = FilterPath::segments($state);

                $this->assertSame([], array_filter($segments, fn (string $segment): bool => preg_match('/^[a-z0-9-]+$/', $segment) !== 1), 'A filter word is a-z, 0-9 and hyphens.');
                $this->assertSame(array_filter([
                    'type' => $types,
                    'room' => ['small', 'medium', 'large'],
                    'burn' => ['short', 'medium', 'long'],
                    'occasion' => $occasions,
                    'price' => ['min' => '500', 'max' => '1500'],
                    'in_stock' => '1',
                    'sort' => $sort === SortOption::Featured ? null : $sort->value,
                    'page' => '3',
                ]), FilterPath::parse($segments));
            }

            $this->assertSame(['price' => ['max' => '650']], FilterPath::parse(FilterPath::segments(['max' => 650])));
            $this->assertSame(['price' => ['min' => '650']], FilterPath::parse(FilterPath::segments(['min' => 650])));
        });
    }
}
