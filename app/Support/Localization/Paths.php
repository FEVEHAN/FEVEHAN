<?php

namespace App\Support\Localization;

/**
 * The address words of the languages after English
 * (docs/20-architecture/40-urls-and-i18n.md › Diller). Routes are written
 * once with their Turkish and English path (lp('hakkimizda', 'about'));
 * a third language gets its own words from lang/<code>/paths.php, a map of
 * English path => its path in that language:
 *
 *   'about' => 'ueber-uns'                          one segment, wherever it stands
 *   'two-factor/cancel' => 'zwei-faktor/abbrechen'  a whole path, when a word differs by place
 *
 * A whole path wins over its segments. Parameters ({order}), file names
 * (index.json) and words the map does not hold stay as the English path has
 * them, so a language added in the panel without a map uses English words.
 */
final class Paths
{
    /** @var array<string, array<string, string>> */
    private static array $maps = [];

    /** The path of a route in a language, from its English path. */
    public static function localize(string $english, string $locale): string
    {
        $map = self::map($locale);

        if ($map === []) {
            return $english;
        }

        if (isset($map[$english])) {
            return $map[$english];
        }

        return implode('/', array_map(
            fn (string $segment): string => str_starts_with($segment, '{') ? $segment : ($map[$segment] ?? $segment),
            explode('/', $english),
        ));
    }

    /**
     * The words of a language, English path => its own.
     *
     * @return array<string, string>
     */
    public static function map(string $locale): array
    {
        if (isset(self::$maps[$locale])) {
            return self::$maps[$locale];
        }

        $file = lang_path($locale.'/paths.php');
        $map = preg_match('/^[a-z]{2,3}$/', $locale) === 1 && is_file($file) ? require $file : [];

        return self::$maps[$locale] = is_array($map) ? $map : [];
    }
}
