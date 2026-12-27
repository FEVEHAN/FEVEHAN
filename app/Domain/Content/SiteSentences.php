<?php

namespace App\Domain\Content;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * The sentences a customer can meet: the lines of lang/en.json (Turkish
 * sentence => English) that the shop writes as fixed text outside the
 * panel's own code (templates, mailables, domain classes, enums, routes,
 * config, the storefront's scripts). A language without a panel of its own
 * (config/shop.php › panel_languages leaves out German, Dutch and French)
 * is complete when it has these; the panel's sentences stay in the panel's
 * languages.
 *
 * The list is read from the code, so a new sentence joins it by itself. A
 * context-marked line ("Bakım@status", __ctx()) belongs when its plain
 * sentence does. The reading is kept in the cache with a fingerprint of
 * the files and is redone when one of them changes.
 */
final class SiteSentences
{
    private const CACHE_KEY = 'site-sentences';

    /** The code the shop's sentences are written in, from the application's root. */
    private const FOLDERS = ['app', 'resources/views', 'routes', 'config', 'resources/js', 'public/js'];

    /** The panel's own code inside those folders: its sentences are read by the staff. */
    private const PANEL = ['app/Filament/', 'app/Providers/Filament/', 'resources/views/filament/', 'resources/js/filament/', 'public/js/filament/', 'public/js/app/'];

    /** @var list<string>|null */
    private static ?array $read = null;

    /**
     * The customer's sentences, in the order of lang/en.json.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        if (self::$read !== null) {
            return self::$read;
        }

        $files = self::files();
        $fingerprint = self::fingerprint($files);

        try {
            $kept = Cache::get(self::CACHE_KEY);
        } catch (Throwable) {
            $kept = null;
        }

        if (is_array($kept) && ($kept['fingerprint'] ?? null) === $fingerprint && is_array($kept['sentences'] ?? null)) {
            return self::$read = $kept['sentences'];
        }

        $sentences = self::read($files);

        try {
            Cache::forever(self::CACHE_KEY, ['fingerprint' => $fingerprint, 'sentences' => $sentences]);
        } catch (Throwable) {
            /* Without a cache the list is read again next time. */
        }

        return self::$read = $sentences;
    }

    /** Forgets the list (tests, and a process that outlives a deploy). */
    public static function forget(): void
    {
        self::$read = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            /* Nothing was kept. */
        }
    }

    /**
     * The files the sentences are read from: absolute path => size and change time.
     *
     * @return array<string, string>
     */
    private static function files(): array
    {
        $files = [];

        foreach (self::FOLDERS as $folder) {
            $root = base_path($folder);

            foreach (File::isDirectory($root) ? File::allFiles($root) : [] as $file) {
                $relative = $folder.'/'.str_replace('\\', '/', $file->getRelativePathname());

                if (! in_array($file->getExtension(), ['php', 'js'], true) || self::isPanel($relative)) {
                    continue;
                }

                $files[$file->getPathname()] = $file->getSize().':'.$file->getMTime();
            }
        }

        $english = lang_path('en.json');

        if (is_file($english)) {
            $files[$english] = filesize($english).':'.filemtime($english);
        }

        ksort($files);

        return $files;
    }

    private static function isPanel(string $relative): bool
    {
        foreach (self::PANEL as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, string>  $files */
    private static function fingerprint(array $files): string
    {
        return hash('xxh128', json_encode($files, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    private static function read(array $files): array
    {
        $english = lang_path('en.json');
        $sentences = is_file($english) ? array_map(strval(...), array_keys((array) json_decode((string) file_get_contents($english), true))) : [];

        if ($sentences === []) {
            return [];
        }

        /* A sentence as the code may spell it between quotes => the sentence. */
        $spellings = [];
        $longest = 0;

        foreach ($sentences as $sentence) {
            foreach (self::spellings($sentence) as $spelling) {
                $spellings[$spelling] = $sentence;
                $longest = max($longest, strlen($spelling));
            }
        }

        $written = [];

        foreach (array_keys($files) as $path) {
            if ($path !== $english) {
                self::collect((string) file_get_contents($path), $spellings, $longest, $written);
            }
        }

        return array_values(array_filter($sentences, function (string $sentence) use ($written): bool {
            if (isset($written[$sentence])) {
                return true;
            }

            /* "Bakım@status": the code writes the plain sentence and names the context beside it. */
            return preg_match('/^(.+)@[a-z]+$/su', $sentence, $marked) === 1 && isset($written[$marked[1]]);
        }));
    }

    /**
     * How a sentence may stand between quotes in PHP, Blade or JavaScript:
     * as it is, with the quote escaped, with a line break or a no-break
     * space written as an escape.
     *
     * @return list<string>
     */
    private static function spellings(string $sentence): array
    {
        $spellings = [$sentence, str_replace("'", "\\'", $sentence), str_replace('"', '\\"', $sentence)];

        foreach ($spellings as $spelling) {
            $spellings[] = strtr($spelling, ["\n" => '\\n', "\u{00A0}" => '\\u{00A0}']);
            $spellings[] = strtr($spelling, ["\n" => '\\n', "\u{00A0}" => '\\u00A0']);
        }

        return array_values(array_unique($spellings));
    }

    /**
     * Notes every sentence a source writes between quotes. Each quote is
     * tried as an opening one with the next unescaped quote of its kind as
     * its end, so an apostrophe in a comment or in the page's own text
     * never hides the texts after it.
     *
     * @param  array<string, string>  $spellings
     * @param  array<string, true>  $written
     */
    private static function collect(string $source, array $spellings, int $longest, array &$written): void
    {
        foreach (["'", '"', '`'] as $quote) {
            $start = strpos($source, $quote);

            while ($start !== false) {
                $end = $start;

                do {
                    $end = strpos($source, $quote, $end + 1);
                } while ($end !== false && $source[$end - 1] === '\\' && $end - $start <= $longest + 1);

                if ($end === false) {
                    break;
                }

                if ($end - $start - 1 <= $longest) {
                    $sentence = $spellings[substr($source, $start + 1, $end - $start - 1)] ?? null;

                    if ($sentence !== null) {
                        $written[$sentence] = true;
                    }
                }

                $start = strpos($source, $quote, $start + 1);
            }
        }
    }
}
