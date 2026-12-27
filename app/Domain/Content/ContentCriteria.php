<?php

namespace App\Domain\Content;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * The content production criteria as checks
 * (docs/10-design-system/66-content-production.md): sentence length and
 * rhythm, word and connective repetition, banned phrases, structure
 * (headings, table, lists), emphasis counts, likeness to other content and,
 * in Turkish, the endings of institution names.
 * Every language is checked the same way; only the word lists differ.
 */
final class ContentCriteria
{
    public const MAX_SENTENCE_WORDS = 16;

    public const MAX_WORD_USES = 5;

    public const MAX_CONNECTIVE_USES = 2;

    public const MAX_PARAGRAPHS_WITHOUT_HEADING = 3;

    /** Paragraphs are long and developed: one shorter than this is a warning. */
    public const MIN_PARAGRAPH_WORDS = 30;

    /** Words inside each emphasis tag over the whole text: [min, max]. */
    public const EMPHASIS = ['strong' => [5, 15], 'em' => [3, 8], 'u' => [2, 6]];

    /** Shared word run with another text that is worth a warning. */
    public const SHINGLE = 6;

    /** @var array<string, list<string>> */
    public const CONNECTIVES = [
        'tr' => ['ve', 'ama', 'üstelik', 'dahası', 'nitekim', 'öte yandan', 'zira'],
        'en' => ['and', 'but', 'moreover', 'furthermore', 'indeed', 'on the other hand', 'for'],
        'de' => ['und', 'aber', 'außerdem', 'darüber hinaus', 'tatsächlich', 'andererseits', 'denn'],
        'nl' => ['en', 'maar', 'bovendien', 'daarnaast', 'inderdaad', 'aan de andere kant', 'want'],
        'fr' => ['et', 'mais', 'de plus', 'en outre', 'en effet', 'd’autre part', 'car'],
    ];

    /** @var array<string, list<string>> */
    public const BANNED = [
        'tr' => [
            'bu bağlamda', 'sonuç olarak', 'özetle', 'genel olarak', 'önemle belirtmek gerekir', 'şüphesiz ki', 'kuşkusuz',
            'unutulmamalıdır ki', 'göz ardı edilmemelidir', 'son derece', 'oldukça', 'profesyonel bir şekilde',
            'hizmet vermekteyiz', 'memnuniyet odaklı', 'kapsamlı', 'benzersiz', 'eşsiz', 'geniş yelpaze', 'her türlü ihtiyaç',
            'bu yazımızda', 'önemli bir konu', 'günümüzde', 'son yıllarda', 'hepimizin bildiği gibi', 'bu noktada',
            'detaylı olarak ele alacağız', 'tüm yönleriyle inceleyeceğiz', 'adım adım anlatacağız',
            'merak edilenleri yanıtlıyoruz', 'uzmanlara göre', 'araştırmalar gösteriyor ki', 'genel kanı şudur',
            'birçok kaynak', 'çoğu kişi', 'doğru tercih yapmak önemlidir', 'kalite her zaman öncelik olmalıdır',
            'bu süreç dikkat gerektirir', 'bütçenizi iyi planlayın', 'karakar',
        ],
        'en' => [
            'in this context', 'in conclusion', 'to sum up', 'in summary', 'in general', 'it should be noted',
            'it is important to note', 'undoubtedly', 'without a doubt', 'it should not be forgotten',
            'should not be overlooked', 'extremely', 'quite', 'in a professional manner', 'customer-focused',
            'satisfaction-oriented', 'comprehensive', 'unique', 'unparalleled', 'unrivalled', 'wide range', 'every need',
            'in this article', 'an important topic', 'nowadays', 'in recent years', 'as we all know', 'at this point',
            'we will cover in detail', 'we will examine every aspect', 'step by step', 'according to experts',
            'studies show', 'research shows', 'many sources', 'most people', 'karakar',
        ],
        'de' => [
            'in diesem zusammenhang', 'abschließend', 'zusammenfassend', 'im allgemeinen', 'es sei darauf hingewiesen',
            'es ist wichtig zu beachten', 'zweifellos', 'ohne zweifel', 'man sollte nicht vergessen',
            'nicht außer acht lassen', 'äußerst', 'ziemlich', 'auf professionelle weise', 'kundenorientiert',
            'zufriedenheitsorientiert', 'umfassend', 'einzigartig', 'unvergleichlich', 'breite palette', 'jeden bedarf',
            'in diesem artikel', 'ein wichtiges thema', 'heutzutage', 'in den letzten jahren', 'wie wir alle wissen',
            'an dieser stelle', 'im detail behandeln', 'in allen facetten', 'schritt für schritt', 'laut experten',
            'studien zeigen', 'viele quellen', 'die meisten menschen', 'karakar',
        ],
        'nl' => [
            'in dit verband', 'tot slot', 'samenvattend', 'kortom', 'in het algemeen', 'er moet worden opgemerkt',
            'het is belangrijk om op te merken', 'ongetwijfeld', 'zonder twijfel', 'men mag niet vergeten',
            'mag niet over het hoofd worden gezien', 'uiterst', 'nogal', 'op professionele wijze', 'klantgericht',
            'tevredenheidsgericht', 'uitgebreid', 'uniek', 'ongeëvenaard', 'breed scala', 'elke behoefte',
            'in dit artikel', 'een belangrijk onderwerp', 'tegenwoordig', 'de laatste jaren', 'zoals we allemaal weten',
            'op dit punt', 'in detail behandelen', 'alle aspecten', 'stap voor stap', 'volgens experts',
            'onderzoek toont aan', 'veel bronnen', 'de meeste mensen', 'karakar',
        ],
        'fr' => [
            'dans ce contexte', 'en conclusion', 'pour résumer', 'en résumé', 'en général', 'il convient de noter',
            'il est important de noter', 'sans aucun doute', 'indubitablement', 'il ne faut pas oublier',
            'ne doit pas être négligé', 'extrêmement', 'de manière professionnelle', 'orienté client',
            'axé sur la satisfaction', 'exhaustif', 'inégalé', 'incomparable', 'sans pareil', 'large gamme',
            'tous les besoins', 'dans cet article', 'un sujet important', 'de nos jours', 'ces dernières années',
            'comme nous le savons tous', 'à ce stade', 'nous aborderons en détail', 'sous tous ses aspects',
            'étape par étape', 'selon les experts', 'les études montrent', 'de nombreuses sources',
            'la plupart des gens', 'karakar',
        ],
    ];

    /** Names of institutions: TDK writes their endings without an apostrophe (“Ticaret Bakanlığına”). */
    private const INSTITUTIONS = 'Bakanlığı|Başkanlığı|Kurumu?|Kurulu?|Heyeti|İdaresi|Odası|Birliği|Mahkemesi|Merkezi|Bankası|Dairesi|Müdürlüğü|Şirketi|Sistemi|Kargo|AŞ';

    /** Words too common to count as repetition. @var array<string, list<string>> */
    private const STOPWORDS = [
        'tr' => [
            'bir', 'bu', 'şu', 'o', 'de', 'da', 'ile', 'için', 'gibi', 'kadar', 'daha', 'en', 'çok', 'az', 'her', 'ne', 'mi', 'mı',
            'mu', 'mü', 'ki', 'ya', 'veya', 'hem', 'ise', 'değil', 'var', 'yok', 'olan', 'olarak', 'sonra', 'önce', 'içinde',
            'üzerinde', 'arasında', 'göre', 'karşı', 'kendi', 'siz', 'biz', 'ben', 'sen', 'onu', 'bunu', 'şey', 'iki', 'üç',
        ],
        'en' => [
            'the', 'a', 'an', 'of', 'to', 'in', 'on', 'at', 'by', 'with', 'from', 'as', 'is', 'are', 'was', 'were', 'be', 'been',
            'it', 'its', 'this', 'that', 'these', 'those', 'or', 'not', 'no', 'you', 'your', 'we', 'our', 'they', 'their', 'than',
            'then', 'so', 'if', 'when', 'while', 'which', 'who', 'what', 'how', 'can', 'will', 'has', 'have', 'had', 'do', 'does',
            'one', 'two', 'three', 'more', 'most', 'less', 'into', 'over', 'under', 'about', 'after', 'before', 'each', 'every',
        ],
        'de' => [
            'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'einer', 'eines', 'oder', 'nicht',
            'kein', 'keine', 'zu', 'in', 'im', 'an', 'am', 'auf', 'bei', 'mit', 'von', 'vom', 'aus', 'als', 'ist', 'sind',
            'war', 'waren', 'sein', 'wird', 'werden', 'es', 'dies', 'diese', 'dieser', 'dieses', 'sie', 'ihr', 'ihre', 'ihren',
            'ihrem', 'ihrer', 'wir', 'uns', 'unser', 'unsere', 'man', 'sich', 'so', 'wenn', 'während', 'wie', 'was', 'wer',
            'kann', 'können', 'hat', 'haben', 'für', 'über', 'unter', 'nach', 'vor', 'auch', 'nur', 'noch', 'mehr', 'zum',
            'zur', 'dass', 'durch', 'um', 'bis', 'jede', 'jeder', 'jedes', 'zwei', 'drei',
        ],
        'nl' => [
            'de', 'het', 'een', 'van', 'in', 'op', 'aan', 'bij', 'met', 'uit', 'als', 'is', 'zijn', 'was', 'waren', 'wordt',
            'worden', 'dit', 'dat', 'deze', 'die', 'of', 'niet', 'geen', 'u', 'uw', 'we', 'wij', 'ons', 'onze', 'ze', 'zij',
            'hun', 'dan', 'dus', 'wanneer', 'terwijl', 'welke', 'wie', 'wat', 'hoe', 'kan', 'kunt', 'kunnen', 'zal', 'heeft',
            'hebben', 'had', 'voor', 'over', 'onder', 'na', 'ook', 'nog', 'meer', 'te', 'om', 'er', 'door', 'tot', 'naar',
            'elke', 'elk', 'één', 'twee', 'drie',
        ],
        'fr' => [
            'le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'à', 'au', 'aux', 'en', 'dans', 'sur', 'par', 'avec', 'pour',
            'sans', 'est', 'sont', 'était', 'être', 'été', 'il', 'elle', 'ils', 'elles', 'ce', 'cet', 'cette', 'ces', 'ou',
            'ne', 'pas', 'vous', 'votre', 'vos', 'nous', 'notre', 'nos', 'leur', 'leurs', 'que', 'qui', 'quoi', 'si', 'quand',
            'comme', 'comment', 'peut', 'pouvez', 'a', 'ont', 'avez', 'plus', 'moins', 'se', 'sa', 'son', 'ses', 'y', 'on',
            'chaque', 'deux', 'trois',
        ],
    ];

    /**
     * Checks one text. $others are the other texts of the same language
     * (label => html) the new one must not resemble; $keywords are the focus
     * phrases that may repeat.
     *
     * @param  array<string, string>  $others
     * @param  list<string>  $keywords
     * @return list<array{level: 'error'|'warning', rule: string, message: string}>
     */
    public static function check(string $html, string $locale = 'tr', array $others = [], array $keywords = []): array
    {
        $issues = [];
        $add = function (string $level, string $rule, string $message) use (&$issues): void {
            $issues[] = ['level' => $level, 'rule' => $rule, 'message' => $message];
        };

        /* Company tokens ([[company.legal]]) are filled in when the page is shown; they are not prose. */
        $html = (string) preg_replace('/\[\[[a-z_.]+\]\]/', '', $html);
        $others = array_map(fn (string $other): string => (string) preg_replace('/\[\[[a-z_.]+\]\]/', '', $other), $others);

        $blocks = self::blocks($html);
        $prose = array_values(array_filter($blocks, fn (array $block): bool => in_array($block['tag'], ['p', 'li'], true)));
        $paragraphs = array_values(array_filter($blocks, fn (array $block): bool => $block['tag'] === 'p'));
        $text = implode(' ', array_column($blocks, 'text'));
        $lower = self::lower($text, $locale);

        /* Sentences: length and rhythm. */
        $lengths = [];
        foreach ($prose as $block) {
            foreach (self::sentences($block['text']) as $sentence) {
                $count = count(self::words($sentence, $locale));
                if ($count === 0) {
                    continue;
                }
                $lengths[] = $count;
                if ($count > self::MAX_SENTENCE_WORDS) {
                    $add('error', 'cümle-uzunluğu', $count.' kelime (en çok '.self::MAX_SENTENCE_WORDS.'): “'.self::short($sentence).'”');
                }
            }
        }
        for ($i = 2, $n = count($lengths); $i < $n; $i++) {
            if (abs($lengths[$i] - $lengths[$i - 1]) <= 1 && abs($lengths[$i - 1] - $lengths[$i - 2]) <= 1 && abs($lengths[$i] - $lengths[$i - 2]) <= 1) {
                $add('warning', 'ritim', 'Art arda üç cümle aynı uzunlukta ('.$lengths[$i - 2].', '.$lengths[$i - 1].', '.$lengths[$i].' kelime), '.($i - 1).'. cümleden başlayarak.');
                $i += 2;
            }
        }
        if (count($lengths) >= 8) {
            $mean = array_sum($lengths) / count($lengths);
            $deviation = sqrt(array_sum(array_map(fn (int $length): float => ($length - $mean) ** 2, $lengths)) / count($lengths));
            if ($deviation < 2.5) {
                $add('warning', 'ritim', 'Cümle uzunlukları tekdüze (ortalama '.round($mean, 1).', sapma '.round($deviation, 1).'); kısa ve uzun cümleleri karıştırın.');
            }
        }

        /* Paragraph openings. */
        $openings = [];
        foreach ($paragraphs as $index => $paragraph) {
            $words = self::words($paragraph['text'], $locale);
            if ($words === []) {
                $add('error', 'boş-paragraf', ($index + 1).'. paragraf boş.');

                continue;
            }
            if (count($words) < self::MIN_PARAGRAPH_WORDS) {
                $add('warning', 'paragraf-uzunluğu', ($index + 1).'. paragraf '.count($words).' kelime (en az '.self::MIN_PARAGRAPH_WORDS.'): “'.self::short($paragraph['text']).'”');
            }
            $first = $words[0];
            $pair = implode(' ', array_slice($words, 0, 2));
            if (isset($openings[$pair])) {
                $add('error', 'paragraf-açılışı', ($index + 1).'. paragraf '.$openings[$pair].'. paragrafla aynı sözlerle başlıyor: “'.$pair.'”.');
            } elseif ($index > 0 && ($previous = self::words($paragraphs[$index - 1]['text'], $locale)) !== [] && $previous[0] === $first) {
                $add('warning', 'paragraf-açılışı', ($index + 1).'. paragraf öncekiyle aynı sözcükle başlıyor: “'.$first.'”.');
            }
            $openings[$pair] ??= $index + 1;
        }

        /* Banned phrases. */
        foreach (self::BANNED[$locale] ?? self::BANNED['en'] as $phrase) {
            $hits = preg_match_all('/(?<![\p{L}\d])'.preg_quote($phrase, '/').'(?![\p{L}\d])/u', $lower);
            if ($hits > 0) {
                $add('error', 'yasaklı-kalıp', '“'.$phrase.'” '.$hits.' kez geçiyor.');
            }
        }

        /* Spelling. */
        if ($locale === 'tr' && preg_match_all('/(?<![\p{L}\d])(?:'.self::INSTITUTIONS.')[’\'][\p{L}]+/u', $text, $matches) > 0) {
            foreach (array_unique($matches[0]) as $name) {
                $add('error', 'kesme', 'Kurum adına gelen ek kesmeyle ayrılmaz: “'.$name.'”.');
            }
        }

        /* Connectives. A word written in capitals is a designation (TS EN 15493), not a conjunction. */
        $spoken = self::lower((string) preg_replace('/(?<![\p{L}\d])\p{Lu}{2,}(?![\p{L}\d])/u', ' ', $text), $locale);
        foreach (self::CONNECTIVES[$locale] ?? [] as $connective) {
            $hits = preg_match_all('/(?<![\p{L}\d])'.preg_quote($connective, '/').'(?![\p{L}\d])/u', $spoken);
            if ($hits > self::MAX_CONNECTIVE_USES) {
                $add('error', 'bağlaç', '“'.$connective.'” '.$hits.' kez (en çok '.self::MAX_CONNECTIVE_USES.').');
            }
        }

        /* Word repetition. */
        $allowed = [];
        foreach ([...$keywords, 'fevehan'] as $keyword) {
            foreach (self::words($keyword, $locale) as $word) {
                $allowed[$word] = true;
            }
        }
        $skip = array_flip([...(self::STOPWORDS[$locale] ?? []), ...explode(' ', implode(' ', self::CONNECTIVES[$locale] ?? []))]);
        $uses = array_count_values(array_filter(
            self::words($text, $locale),
            fn (string $word): bool => mb_strlen($word) > 3 && ! isset($skip[$word]) && ! isset($allowed[$word]) && ! is_numeric($word),
        ));
        arsort($uses);
        foreach ($uses as $word => $count) {
            if ($count <= self::MAX_WORD_USES) {
                break;
            }
            $add('warning', 'sözcük-tekrarı', '“'.$word.'” '.$count.' kez (en çok '.self::MAX_WORD_USES.').');
        }

        /* Structure. */
        $run = 0;
        foreach ($blocks as $block) {
            if (in_array($block['tag'], ['h2', 'h3'], true)) {
                $run = 0;
            } elseif ($block['tag'] === 'p' && ++$run === self::MAX_PARAGRAPHS_WITHOUT_HEADING + 1) {
                $add('error', 'başlık-aralığı', 'Başlıksız art arda '.self::MAX_PARAGRAPHS_WITHOUT_HEADING.' paragraftan fazlası var: “'.self::short($block['text']).'”');
            }
        }
        $counts = self::counts($html);
        if ($counts['h1'] > 0) {
            $add('error', 'h1', 'Gövdede <h1> olmaz; başlık sayfanın kendisindedir.');
        }
        if ($counts['h2'] === 0) {
            $add('error', 'başlık', 'Hiç <h2> yok.');
        }
        foreach (['table' => 'tablo', 'ul' => 'madde işaretli liste', 'ol' => 'numaralı liste'] as $tag => $name) {
            if ($counts[$tag] === 0) {
                $add('error', 'yapı', 'En az bir '.$name.' (<'.$tag.'>) gerekli.');
            }
        }

        /* Emphasis. */
        $emphasised = self::emphasised($html, $locale);
        foreach (self::EMPHASIS as $tag => [$min, $max]) {
            $count = count(self::words(implode(' ', $emphasised[$tag]), $locale));
            if ($count < $min || $count > $max) {
                $add('error', 'vurgu', '<'.$tag.'> içinde '.$count.' sözcük ('.$min.'–'.$max.' olmalı).');
            }
        }
        foreach ($blocks as $block) {
            if ($block['tag'] === 'p' && count($block['emphasis']) > 1) {
                $add('error', 'vurgu', 'Bir paragrafta birden çok vurgu türü ('.implode(', ', $block['emphasis']).'): “'.self::short($block['text']).'”');
            }
        }

        /* Likeness to the other texts. */
        $ownSentences = [];
        foreach ($prose as $block) {
            foreach (self::sentences($block['text']) as $sentence) {
                $words = self::words($sentence, $locale);
                if (count($words) >= 4) {
                    $ownSentences[implode(' ', $words)] = $sentence;
                }
            }
        }
        if (count($ownSentences) < array_sum(array_map(fn (array $block): int => count(array_filter(self::sentences($block['text']), fn (string $s): bool => count(self::words($s, $locale)) >= 4)), $prose))) {
            $add('error', 'yineleme', 'Yazının içinde aynı cümle birden çok kez geçiyor.');
        }
        $ownShingles = self::shingles(self::words($text, $locale));
        $ownEmphasis = array_map(fn (string $phrase): string => implode(' ', self::words($phrase, $locale)), array_merge(...array_values($emphasised)));

        foreach ($others as $label => $other) {
            $otherBlocks = self::blocks($other);
            $otherText = implode(' ', array_column($otherBlocks, 'text'));
            $same = [];
            foreach ($otherBlocks as $block) {
                foreach (self::sentences($block['text']) as $sentence) {
                    $key = implode(' ', self::words($sentence, $locale));
                    if (isset($ownSentences[$key])) {
                        $same[$key] = $ownSentences[$key];
                    }
                }
            }
            foreach ($same as $sentence) {
                $add('error', 'benzerlik', '“'.$label.'” ile aynı cümle: “'.self::short($sentence).'”');
            }
            $shared = array_keys(array_intersect_key($ownShingles, self::shingles(self::words($otherText, $locale))));
            /* A run inside a sentence already reported as identical is not reported twice. */
            $fresh = array_values(array_filter($shared, function (string $run) use ($same): bool {
                foreach (array_keys($same) as $key) {
                    if (str_contains($key, $run)) {
                        return false;
                    }
                }

                return true;
            }));
            if ($fresh !== []) {
                $add('warning', 'benzerlik', '“'.$label.'” ile '.count($fresh).' ortak '.self::SHINGLE.' sözcüklük dizi; ilki: “'.$fresh[0].'”.');
            }
            $otherEmphasis = array_map(fn (string $phrase): string => implode(' ', self::words($phrase, $locale)), array_merge(...array_values(self::emphasised($other, $locale))));
            foreach (array_intersect($ownEmphasis, $otherEmphasis) as $phrase) {
                if ($phrase !== '') {
                    $add('warning', 'vurgu', '“'.$label.'” içinde de vurgulanan söz: “'.$phrase.'”.');
                }
            }
        }

        return $issues;
    }

    /**
     * The text blocks in reading order.
     *
     * @return list<array{tag: string, text: string, emphasis: list<string>}>
     */
    public static function blocks(string $html): array
    {
        $blocks = [];
        foreach (self::xpath($html)->query('//h1|//h2|//h3|//h4|//p|//li|//td|//th') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            /* A list item or cell that wraps paragraphs is read through them. */
            if (in_array($node->nodeName, ['li', 'td', 'th'], true) && $node->getElementsByTagName('p')->length > 0) {
                continue;
            }
            $emphasis = [];
            foreach (array_keys(self::EMPHASIS) as $tag) {
                if ($node->getElementsByTagName($tag)->length > 0 || ($tag === 'strong' && $node->getElementsByTagName('b')->length > 0) || ($tag === 'em' && $node->getElementsByTagName('i')->length > 0)) {
                    $emphasis[] = $tag;
                }
            }
            $blocks[] = [
                'tag' => $node->nodeName,
                'text' => trim((string) preg_replace('/\s+/u', ' ', $node->textContent)),
                'emphasis' => $emphasis,
            ];
        }

        return $blocks;
    }

    /** @return list<string> */
    public static function sentences(string $text): array
    {
        /* Decimal numbers, times and abbreviations with a period inside a sentence do not end it. */
        $guarded = (string) preg_replace('/(\d)[.:](\d)/u', '$1§$2', $text);
        $guarded = (string) preg_replace('/\b(vb|vs|bkz|örn|no|dr|sn|yy|e\.g|i\.e|etc|approx|mr|mrs|ms)\./iu', '$1§', $guarded);
        $parts = preg_split('/(?<=[.!?…])["”’)\]]*\s+(?=[\p{Lu}\d“"‘(])/u', $guarded) ?: [];

        return array_values(array_filter(array_map(fn (string $part): string => trim(str_replace('§', '.', $part)), $parts), fn (string $part): bool => $part !== ''));
    }

    /** @return list<string> lower-cased words */
    public static function words(string $text, string $locale = 'tr'): array
    {
        preg_match_all('/[\p{L}\d]+(?:[’\'\-][\p{L}\d]+)*/u', self::lower($text, $locale), $matches);

        return $matches[0];
    }

    /**
     * Lower case by the language's own rule. Outside Turkish the dotted capital
     * of a Turkish name (MERSİS) becomes a plain i: left to the default it turns
     * into an i with a combining dot, which splits the word in two.
     */
    private static function lower(string $text, string $locale): string
    {
        return $locale === 'tr' ? mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $text)) : mb_strtolower(str_replace('İ', 'i', $text));
    }

    /** @param  list<string>  $words @return array<string, string> */
    private static function shingles(array $words): array
    {
        $shingles = [];
        for ($i = 0, $n = count($words) - self::SHINGLE; $i <= $n; $i++) {
            $run = implode(' ', array_slice($words, $i, self::SHINGLE));
            $shingles[$run] = $run;
        }

        return $shingles;
    }

    /** @return array<string, list<string>> the emphasised phrases by tag */
    private static function emphasised(string $html, string $locale): array
    {
        $xpath = self::xpath($html);
        $found = [];
        foreach (['strong' => '//strong|//b', 'em' => '//em|//i', 'u' => '//u'] as $tag => $query) {
            $found[$tag] = [];
            foreach ($xpath->query($query) as $node) {
                $found[$tag][] = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
            }
        }

        return $found;
    }

    /** @return array<string, int> */
    private static function counts(string $html): array
    {
        $xpath = self::xpath($html);
        $counts = [];
        foreach (['h1', 'h2', 'h3', 'table', 'ul', 'ol', 'p'] as $tag) {
            $counts[$tag] = $xpath->query('//'.$tag)->length;
        }

        return $counts;
    }

    private static function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private static function short(string $text): string
    {
        return mb_strlen($text) > 90 ? mb_substr($text, 0, 90).'…' : $text;
    }
}
