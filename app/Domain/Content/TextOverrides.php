<?php

namespace App\Domain\Content;

use App\Domain\Content\ServicePages\ServicePageTexts;
use App\Models\TextOverride;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;
use Throwable;

/**
 * The sentences of the storefront pages the panel rewrote (Ayarlar › Sayfa
 * Metinleri). Every sentence in a template goes through the translation helper with its Turkish text as the key,
 * so the Turkish sentence is the key: an override replaces what the
 * translator returns for it, in Turkish or in English, on every page that
 * uses the sentence. Nothing in the templates changes; the loader
 * (OverridingLoader) merges the stored overrides over lang/en.json.
 */
final class TextOverrides
{
    private const CACHE_KEY = 'text-overrides';

    private const VERSION_KEY = 'text-overrides-version';

    private const SCRIPT_KEY = 'text-overrides-scripts';

    /** The languages the scripts carry themselves: Turkish is written in them, English is their built-in table. */
    private const SCRIPT_LANGUAGES = [Locales::DEFAULT, 'en'];

    /** A condition of a sentence that changes with a number: {1} or [0,*]. */
    private const SELECTOR = '(?:\{\d+\}|\[\d+,(?:\d+|\*)\])';

    /** Turkish case endings and postpositions (tr_suffix): another language has none, so it may leave them out. */
    private const GRAMMAR = '/^:(suffix\w*|at\d*|from|with|\w+_suffix)$/';

    /** The version this process has loaded (a queue worker lives across saves). */
    private static ?string $seen = null;

    public static function hash(string $source): string
    {
        return sha1($source);
    }

    /**
     * Stored overrides of a language: source sentence => new sentence.
     *
     * @return array<string, string>
     */
    public static function for(string $locale): array
    {
        try {
            return self::all()[$locale] ?? [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Every stored override, by language; read row by row without models, so ten thousand of them cost little.
     *
     * @return array<string, array<string, string>>
     */
    private static function all(): array
    {
        /* Kept for the request (or the job): the translator asks once per language, the page head once more. */
        if (app()->bound(self::CACHE_KEY)) {
            return app(self::CACHE_KEY);
        }

        $all = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $all = [];

            foreach (TextOverride::query()->toBase()->select(['locale', 'source', 'value'])->orderBy('id')->cursor() as $row) {
                $all[$row->locale][$row->source] = $row->value;
            }

            return $all;
        });

        app()->instance(self::CACHE_KEY, $all);

        return $all;
    }

    /** Called when an override is saved or deleted: the next read starts again. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::SCRIPT_KEY);
        app()->forgetInstance(self::CACHE_KEY);
        Cache::forever(self::VERSION_KEY, uniqid('', true));
        self::$seen = null;

        if (app()->resolved('translator')) {
            app('translator')->setLoaded([]);
        }
    }

    /** Changes with every save: a cache that holds translated text carries it in its key (the search index). */
    public static function version(): string
    {
        try {
            return (string) Cache::get(self::VERSION_KEY, '');
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * What the page's scripts need of a language, as data for
     * storefront.js › t(): the sentences resources/js prints itself.
     *
     * - Turkish and English: the panel's wording only (Turkish is written
     *   in the scripts, English is their built-in table).
     * - Any other language: every such sentence the language has a line for
     *   (lang/<code>.json with the panel's wording over it), and under
     *   "#one" the forms after the number one (lang/<code>/scripts.php).
     *
     * @return array<string, string|array<string, string>>
     */
    public static function scriptLines(string $locale): array
    {
        $ownTable = in_array($locale, self::SCRIPT_LANGUAGES, true);

        if ($ownTable && self::for($locale) === []) {
            return [];
        }

        try {
            $stamp = self::scriptStamp();
            $scripts = Cache::get(self::SCRIPT_KEY);

            /* A new build or a new sentence is another stamp: the list kept from before a deploy is read again. */
            if (! is_array($scripts) || ($scripts['stamp'] ?? null) !== $stamp || ! isset($scripts['printed'], $scripts['lines'])) {
                $scripts = ['stamp' => $stamp, ...self::scriptSentences()];
                Cache::forever(self::SCRIPT_KEY, $scripts);
            }
        } catch (Throwable) {
            return [];
        }

        if ($ownTable) {
            return $scripts['lines'][$locale] ?? [];
        }

        $translator = app('translator');
        $lines = [];

        foreach ($scripts['printed'] as $sentence) {
            $line = $translator->get($sentence, [], $locale, false);

            if (is_string($line) && $line !== $sentence) {
                $lines[$sentence] = $line;
            }
        }

        $one = self::singular($locale);

        return $one === [] ? $lines : [...$lines, '#one' => $one];
    }

    /** The scripts and lang/en.json as they are on disk now: sizes and change times, read once a request. */
    private static function scriptStamp(): string
    {
        return once(function (): string {
            $parts = [];

            foreach (self::scriptFiles() as $file) {
                $parts[] = $file->getRelativePathname().':'.$file->getSize().':'.$file->getMTime();
            }

            $english = lang_path('en.json');
            $parts[] = is_file($english) ? filesize($english).':'.filemtime($english) : '';

            return md5(implode('|', $parts));
        });
    }

    /**
     * The storefront's script files (the panel's own are not the customer's).
     *
     * @return list<SplFileInfo>
     */
    private static function scriptFiles(): array
    {
        $files = [];

        foreach ([resource_path('js'), public_path('js')] as $folder) {
            foreach (File::isDirectory($folder) ? File::allFiles($folder) : [] as $file) {
                if ($file->getExtension() === 'js' && ! str_contains($file->getRelativePathname(), 'filament')) {
                    $files[] = $file;
                }
            }
        }

        return $files;
    }

    /**
     * The sentences the scripts print (quoted texts that are translation
     * keys or were rewritten in the panel), and the panel's wording of
     * them by language.
     *
     * @return array{printed: list<string>, lines: array<string, array<string, string>>}
     */
    private static function scriptSentences(): array
    {
        /* Every quoted text of the scripts, as written between its quotes. */
        $quotedTexts = [];

        foreach (self::scriptFiles() as $file) {
            preg_match_all('/\'((?:[^\'\\\\\n]|\\\\.)+)\'|"((?:[^"\\\\\n]|\\\\.)+)"/', $file->getContents(), $quoted);
            $quotedTexts += array_flip(array_map(stripslashes(...), array_filter([...$quoted[1], ...$quoted[2]], fn (string $text): bool => $text !== '')));
        }

        $english = lang_path('en.json');
        $sentences = is_file($english) ? (array) json_decode((string) file_get_contents($english), true) : [];
        $lines = [];

        foreach (self::all() as $language => $overrides) {
            $lines[$language] = array_intersect_key($overrides, $quotedTexts);
            $sentences += $overrides;
        }

        return [
            'printed' => array_map(strval(...), array_keys(array_intersect_key($quotedTexts, $sentences))),
            'lines' => array_filter($lines),
        ];
    }

    /**
     * A language's forms after the number one, source sentence => its
     * singular (":count ürün" => ":count Produkt"): lang/<code>/scripts.php.
     *
     * @return array<string, string>
     */
    private static function singular(string $locale): array
    {
        $file = lang_path($locale.'/scripts.php');
        $forms = preg_match('/^[a-z]{2,3}$/', $locale) === 1 && is_file($file) ? require $file : [];

        return is_array($forms['one'] ?? null) ? $forms['one'] : [];
    }

    /**
     * A long-lived process (queue worker) calls this before each job: when
     * the panel saved texts since it last looked, the translator starts again.
     */
    public static function refresh(): void
    {
        $version = (string) Cache::get(self::VERSION_KEY, '');

        if (self::$seen !== null && self::$seen !== $version) {
            app()->forgetInstance(self::CACHE_KEY);

            if (app()->resolved('translator')) {
                app('translator')->setLoaded([]);
            }
        }

        self::$seen = $version;
    }

    /**
     * The sentences of a storefront page: every sentence passed to the translation helper in its template and
     * in the partials the template includes and in the page's data class, in the order they appear.
     * Sentences built from variables are not found (they are not fixed text).
     *
     * @return list<string>
     */
    public static function sentences(string $view): array
    {
        $found = [];

        foreach ([...self::templateFiles($view), ...self::dataFiles($view)] as $file) {
            $source = (string) file_get_contents($file);
            $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);

            preg_match_all('/(?<![\w>$])(?:__|trans_choice)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/s', $source, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $text = ($match[1] ?? '') !== ''
                    ? strtr($match[1], ['\\\'' => "'", '\\\\' => '\\'])
                    : stripcslashes((string) preg_replace_callback('/\\\\u\{([0-9A-Fa-f]+)\}/', fn (array $code): string => mb_chr((int) hexdec($code[1])), $match[2] ?? ''));

                if (preg_match('/\p{L}/u', $text) === 1 && ! in_array($text, $found, true)) {
                    $found[] = $text;
                }
            }
        }

        /* A page with a form in İçerik is worded there; the same sentence is not offered twice. */
        if (! str_starts_with($view, 'pages.')) {
            return $found;
        }

        return array_values(array_diff($found, ServicePageTexts::sentences(Str::afterLast($view, '.'))));
    }

    /**
     * The class that gives a content page its data (CareHubPage for
     * pages.content.care-hub) holds sentences of its own, and an e-mail has its
     * text part and its Mailable (subject, preview text): those files are read too.
     *
     * @return list<string>
     */
    private static function dataFiles(string $view): array
    {
        if (str_starts_with($view, 'mail.') && ! str_starts_with($view, 'mail.layouts.')) {
            $name = substr($view, 5);

            /* The Mailable (in app/Mail or a folder of it) and the traits of app/Mail/Concerns it words its lines with. */
            $class = collect([app_path('Mail/'.Str::studly($name).'.php'), ...File::glob(app_path('Mail/*/'.Str::studly($name).'.php'))])->first(fn (string $file): bool => is_file($file));
            $traits = [];

            if ($class !== null) {
                preg_match_all('/^\s*use\s+([A-Z]\w+(?:\s*,\s*[A-Z]\w+)*)\s*;/m', File::get($class), $used);

                foreach ($used[1] as $list) {
                    foreach (preg_split('/\s*,\s*/', $list) ?: [] as $trait) {
                        $traits[] = app_path('Mail/Concerns/'.$trait.'.php');
                    }
                }
            }

            return array_values(array_filter([
                resource_path('views/mail/text/'.$name.'.blade.php'),
                $class,
                ...$traits,
            ], fn (?string $file): bool => $file !== null && is_file($file)));
        }

        /* The menus and the footer take their links' names from the storefront class. */
        if (str_starts_with($view, 'components.shell.')) {
            return [app_path('View/Storefront.php')];
        }

        if (! str_starts_with($view, 'pages.content.')) {
            return [];
        }

        $file = app_path('Domain/Content/Pages/'.Str::studly(substr($view, 14)).'Page.php');

        return is_file($file) ? [$file] : [];
    }

    /**
     * The tokens a new sentence must keep: :placeholders and <0>…</0> tags.
     *
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        preg_match_all('/:[a-z_]+\d*|<\/?\d+\/?>/', $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    /** A sentence written for a number: "{1} :count ürün|[0,*] :count ürün". */
    public static function isChoice(?string $text): bool
    {
        return $text !== null && preg_match('/^\s*'.self::SELECTOR.'.*\|/s', $text) === 1;
    }

    /**
     * What is wrong with a new sentence, in the panel's words; empty when it
     * can be saved. The rules are the language file's own (TranslationsTest):
     * every placeholder and tag of the Turkish sentence stays, except the
     * Turkish case endings in another language, and except what the built-in
     * line of that language words with values of its own. On top of that the
     * tags close in order, no other markup is typed, and a sentence that
     * changes with a number keeps its conditions and dividers, because a
     * broken one is printed on the page as it is.
     *
     * @param  ?string  $builtIn  the line lang/<code>.json has for the sentence
     * @param  bool  $counted  the sentence is chosen by a number although the Turkish key has one form
     * @return list<string>
     */
    public static function problems(string $source, string $value, string $locale, ?string $builtIn = null, bool $counted = false): array
    {
        $problems = [];
        $known = [...self::tokens($source), ...self::tokens((string) $builtIn)];
        $required = self::tokens($source);

        if ($locale !== 'tr') {
            $required = array_filter($required, fn (string $token): bool => preg_match(self::GRAMMAR, $token) !== 1);
            $own = array_filter(array_diff(self::tokens((string) $builtIn), self::tokens($source)), fn (string $token): bool => $token[0] === ':');

            if ($own !== []) {
                $required = array_intersect($required, self::tokens((string) $builtIn));
            }
        }

        $missing = array_diff($required, self::tokens($value));

        if ($missing !== []) {
            $problems[] = __('Cümlede şunlar kalmalı: :tokens', ['tokens' => implode(' ', $missing)]);
        }

        $unknown = array_filter(array_diff(self::tokens($value), $known), fn (string $token): bool => $token[0] === '<');

        if ($unknown !== []) {
            $problems[] = __('Türkçe cümlede olmayan etiket: :tokens', ['tokens' => implode(' ', $unknown)]);
        } elseif (! self::tagsClose($value) && self::tagsClose($source)) {
            $problems[] = __('Açılan her etiket sırasıyla kapanmalı; örneğin <0>…</0>.');
        }

        if (preg_match('/<(?!\/?\d+\/?>)/', $value) === 1 && preg_match('/<(?!\/?\d+\/?>)/', $source.$builtIn) !== 1) {
            $problems[] = __('“<” işareti yalnız numaralı etiketlerde kullanılır; örneğin <0>…</0>.');
        }

        $segments = explode('|', $value);
        $conditioned = array_map(fn (string $segment): bool => preg_match('/^\s*'.self::SELECTOR.'/', $segment) === 1, $segments);
        $rest = implode('|', array_map(fn (string $segment): string => (string) preg_replace('/^\s*'.self::SELECTOR.'/', '', $segment), $segments));
        $stray = preg_match('/'.self::SELECTOR.'|\{\d|\[\d+,|\d\}|,\s*(?:\d+|\*)\]/', $rest) === 1;

        if (self::isChoice($source) || $counted || str_contains((string) $builtIn, '|')) {
            $open = preg_match('/\[\d+,\*\]/', $value) === 1;

            if ($stray || (in_array(true, $conditioned, true) && (in_array(false, $conditioned, true) || ! $open))) {
                $problems[] = __('Sayıya göre değişen cümlede her bölüm kendi koşuluyla başlar ve bölümler dik çizgiyle ayrılır. Örnek: :example', ['example' => $builtIn ?? $source]);
            }
        } elseif ($stray || in_array(true, $conditioned, true)) {
            $problems[] = __('Bu cümle sayıya göre değişmez: süslü ya da köşeli ayraçlı koşul yazılamaz.');
        }

        return $problems;
    }

    /** The numbered tags of a sentence close in the order they open (<0/> stands alone). */
    private static function tagsClose(string $text): bool
    {
        preg_match_all('/<(\/?)(\d+)(\/?)>/', $text, $tags, PREG_SET_ORDER);
        $open = [];

        foreach ($tags as [, $closing, $number, $alone]) {
            if ($alone !== '') {
                continue;
            }

            if ($closing === '') {
                $open[] = $number;
            } elseif (array_pop($open) !== $number) {
                return false;
            }
        }

        return $open === [];
    }

    /**
     * The template files of a view: the view and, recursively, what it includes.
     *
     * @param  array<string, true>  $seen
     * @return list<string>
     */
    private static function templateFiles(string $view, array &$seen = []): array
    {
        try {
            $file = view()->getFinder()->find($view);
        } catch (Throwable) {
            return [];
        }

        if (isset($seen[$file])) {
            return [];
        }

        $seen[$file] = true;
        $files = [$file];

        preg_match_all('/@include(?:If|When|First)?\(\s*(?:[^,\'"]*,\s*)?[\'"]([\w.\-:]+)[\'"]/', File::get($file), $includes);

        foreach ($includes[1] as $name) {
            array_push($files, ...self::templateFiles($name, $seen));
        }

        /* The components the template draws (<x-buy-box>, <x-mail.totals>, <livewire:cart.drawer>) hold sentences of the page too; the layout and the shared shell are listed on their own. */
        preg_match_all('/<(x-|livewire:)([a-z0-9][\w.\-]*)/', File::get($file), $components, PREG_SET_ORDER);

        foreach ($components as [, $kind, $name]) {
            if ($kind === 'x-' && preg_match('/^(layouts?|shell|slot)\b/', $name) === 1) {
                continue;
            }

            array_push($files, ...self::templateFiles(($kind === 'x-' ? 'components.' : 'livewire.').$name, $seen));
        }

        return $files;
    }
}
