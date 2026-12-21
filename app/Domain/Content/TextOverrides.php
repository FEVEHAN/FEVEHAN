<?php

namespace App\Domain\Content;

use App\Domain\Content\ServicePages\ServicePageTexts;
use App\Models\TextOverride;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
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
            $all = Cache::rememberForever(self::CACHE_KEY, fn (): array => TextOverride::query()->get(['locale', 'source', 'value'])
                ->groupBy('locale')
                ->map(fn ($rows): array => $rows->pluck('value', 'source')->all())
                ->all());
        } catch (Throwable) {
            return [];
        }

        return $all[$locale] ?? [];
    }

    /** Called when an override is saved or deleted: the next read starts again. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forever(self::VERSION_KEY, uniqid('', true));
        self::$seen = null;

        if (app()->resolved('translator')) {
            app('translator')->setLoaded([]);
        }
    }

    /**
     * A long-lived process (queue worker) calls this before each job: when
     * the panel saved texts since it last looked, the translator starts again.
     */
    public static function refresh(): void
    {
        $version = (string) Cache::get(self::VERSION_KEY, '');

        if (self::$seen !== null && self::$seen !== $version && app()->resolved('translator')) {
            app('translator')->setLoaded([]);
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

            preg_match_all('/(?<![\w>$])__\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/s', $source, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $text = ($match[1] ?? '') !== ''
                    ? strtr($match[1], ['\\\'' => "'", '\\\\' => '\\'])
                    : stripcslashes($match[2] ?? '');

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

            return array_values(array_filter([
                resource_path('views/mail/text/'.$name.'.blade.php'),
                app_path('Mail/'.Str::studly($name).'.php'),
            ], 'is_file'));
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
        preg_match_all('/:[a-z_]+|<\/?\d+\/?>/', $text, $matches);

        return array_values(array_unique($matches[0]));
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

        return $files;
    }
}
