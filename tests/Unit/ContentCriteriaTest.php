<?php

namespace Tests\Unit;

use App\Domain\Content\ContentCriteria;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The content production criteria (docs/10-design-system/66-content-production.md)
 * on a text that meets them all, changed in one place at a time; and the
 * published legal texts, which must meet them in both languages.
 */
class ContentCriteriaTest extends TestCase
{
    private const TEXT = '<h2>Fitil Nasıl Kısaltılır?</h2>'
        .'<p>Mum soğuyunca fitili beş milimetreye indirin. <strong>Uzun fitil alevi büyütür, camı karartır.</strong> Kararan yüzey kuru bezle silinir, iz bırakmaz. Elinizde özel makas yoksa keskin bir tırnak makası aynı işi görür; yeter ki ipi ezmesin.</p>'
        .'<ul><li>Fitil makası</li><li>Kuru bez</li></ul>'
        .'<h2>Hangi Boy Kaç Saat Yanar?</h2>'
        .'<table><tr><th>Boy</th><th>Süre</th></tr><tr><td>Küçük</td><td>20 saat</td></tr></table>'
        .'<p>Süreyi oda sıcaklığı, hava akımı, yakma alışkanlığı belirler. <em>İlk yakış iki saat sürmeli</em> ki eriyen bölge cama ulaşsın. Yarıda söndürülen ürün ortadan çöker. Sonraki akşamlarda bu çukur derinleşir; fitil kendi eriyiğinde boğulur, alev titrer.</p>'
        .'<ol><li>Yüzeyi düzleyin.</li><li>Fitili kısaltıp yeniden yakın.</li></ol>'
        .'<h3>Söndürürken nelere bakılır?</h3>'
        .'<p>Üflemek yerine kapakla örtün. Duman odaya yayılmaz, koku temiz kalır. <u>Sıvı balmumunu taşımayın</u>; donması yaklaşık bir saat alır. Kapağı hemen kaldırırsanız biriken ısı yüzünden cam çatlayabilir, bu yüzden biraz bekleyip ondan sonra açın.</p>';

    /** @return list<string> the rules broken as errors */
    private function broken(string $html, string $locale = 'tr', array $others = []): array
    {
        $errors = array_filter(ContentCriteria::check($html, $locale, $others), fn (array $issue): bool => $issue['level'] === 'error');

        return array_values(array_unique(array_column($errors, 'rule')));
    }

    public function test_a_text_that_meets_the_criteria_has_no_error(): void
    {
        $this->assertSame([], $this->broken(self::TEXT));
    }

    /** @return array<string, array{string, string, string}> */
    public static function mistakes(): array
    {
        return [
            'a sentence over sixteen words' => ['Üflemek yerine kapakla örtün.', 'Üflemek yerine kapakla örtün ki duman odaya yayılmasın, perdeye sinmesin, koku temiz kalsın, cam da kararmasın, fitil de ezilmesin.', 'cümle-uzunluğu'],
            'a banned phrase' => ['<li>Kuru bez</li>', '<li>Eşsiz bir bez</li>', 'yasaklı-kalıp'],
            'a connective used three times' => ['oda sıcaklığı, hava akımı, yakma alışkanlığı', 've ve ve', 'bağlaç'],
            'a page heading in the body' => ['<h2>Fitil Nasıl Kısaltılır?</h2>', '<h1>Fitil Nasıl Kısaltılır?</h1>', 'h1'],
            'no numbered list' => ['<ol><li>Yüzeyi düzleyin.</li><li>Fitili kısaltıp yeniden yakın.</li></ol>', '', 'yapı'],
            'no table' => ['<table><tr><th>Boy</th><th>Süre</th></tr><tr><td>Küçük</td><td>20 saat</td></tr></table>', '', 'yapı'],
            'nothing underlined' => ['<u>Sıvı balmumunu taşımayın</u>', 'Sıvı balmumunu taşımayın', 'vurgu'],
            'two kinds of emphasis in one paragraph' => ['Yarıda söndürülen ürün', '<u>Yarıda söndürülen</u> ürün', 'vurgu'],
            'the same sentence twice' => ['Duman odaya yayılmaz, koku temiz kalır.', 'Kararan yüzey kuru bezle silinir, iz bırakmaz.', 'yineleme'],
            'two paragraphs with one opening' => ['Üflemek yerine kapakla', 'Mum soğuyunca kapakla', 'paragraf-açılışı'],
            'an institution with an apostrophe' => ['<li>Kuru bez</li>', '<li>Ticaret Bakanlığı’na bildirim</li>', 'kesme'],
        ];
    }

    #[DataProvider('mistakes')]
    public function test_each_mistake_is_an_error(string $right, string $wrong, string $rule): void
    {
        $this->assertSame(1, substr_count(self::TEXT, $right));
        $this->assertContains($rule, $this->broken(str_replace($right, $wrong, self::TEXT)));
    }

    public function test_more_than_three_paragraphs_need_a_heading_between_them(): void
    {
        $paragraph = fn (string $word): string => "<p>{$word} durur.</p>";

        $this->assertNotContains('başlık-aralığı', $this->broken('<h2>Boy</h2>'.implode('', array_map($paragraph, ['Bir', 'İki', 'Üç']))));
        $this->assertContains('başlık-aralığı', $this->broken('<h2>Boy</h2>'.implode('', array_map($paragraph, ['Bir', 'İki', 'Üç', 'Dört']))));
    }

    public function test_a_sentence_of_another_text_is_an_error(): void
    {
        $this->assertSame(['benzerlik'], $this->broken(self::TEXT, 'tr', ['Bakım rehberi' => '<p>Yarıda söndürülen ürün ortadan çöker.</p>']));
    }

    public function test_every_language_has_its_own_words_and_only_turkish_the_rule_for_institutions(): void
    {
        $this->assertContains('yasaklı-kalıp', $this->broken('<p>Studies show that a short wick burns longer.</p>', 'en'));
        $this->assertNotContains('yasaklı-kalıp', $this->broken('<p>Studies show that a short wick burns longer.</p>', 'tr'));
        $this->assertNotContains('kesme', $this->broken('<p>Ticaret Bakanlığı’na yazın.</p>', 'en'));
    }

    public function test_a_designation_in_capitals_is_not_counted_as_a_connective(): void
    {
        $standards = '<p>TS EN 15493 behandelt brandveiligheid. TS EN 15494 bepaalt de tekens. TS EN 15426 beschrijft de roettest.</p>';

        $this->assertNotContains('bağlaç', $this->broken($standards, 'nl'));
        $this->assertContains('bağlaç', $this->broken('<p>Kaars en lont, pot en deksel, glas en was horen bij elkaar.</p>', 'nl'));
    }

    public function test_a_turkish_capital_does_not_split_a_word_in_another_language(): void
    {
        $this->assertSame(['die', 'mersis-nummer', 'steht', 'im', 'etbis-eintrag'], ContentCriteria::words('Die MERSİS-Nummer steht im ETBİS-Eintrag', 'de'));
        $this->assertSame(['mersis', 'kaydı'], ContentCriteria::words('MERSİS Kaydı', 'tr'));
    }

    public function test_the_published_legal_texts_meet_the_criteria_in_both_languages(): void
    {
        $pages = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/database/data/seed/pages.json'), true, flags: JSON_THROW_ON_ERROR);
        $errors = [];

        foreach (['tr', 'en'] as $locale) {
            $bodies = array_filter(array_map(fn (array $page): ?string => $page['body'][$locale] ?? null, array_column($pages, null, 'key')));
            $this->assertCount(17, $bodies);

            foreach ($bodies as $key => $body) {
                foreach (ContentCriteria::check($body, $locale, array_diff_key($bodies, [$key => true])) as $issue) {
                    if ($issue['level'] === 'error') {
                        $errors[] = "{$key} {$locale}: {$issue['message']}";
                    }
                }
            }
        }

        $this->assertSame([], $errors);
    }
}
