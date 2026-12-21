<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Numbered tags in a translated sentence (docs/20-architecture/40-urls-and-i18n.md
 * › Çeviri sistemi): "Zaten hesabınız var mı? <0>Giriş Yapın</0>". The text is
 * escaped as a whole; only the opening tags built on the server are inserted.
 */
final class Tagged
{
    /**
     * @param  array<int, string>  $tags
     */
    public static function render(string $text, array $tags = []): HtmlString
    {
        $html = e($text, false);

        foreach ($tags as $index => $open) {
            $name = self::tagName($open);
            $html = str_replace(
                ['&lt;'.$index.'&gt;', '&lt;/'.$index.'&gt;'],
                [$open, $name ? '</'.$name.'>' : ''],
                $html,
            );
        }

        return new HtmlString($html);
    }

    private static function tagName(string $open): ?string
    {
        return preg_match('/^<\s*([a-z][a-z0-9-]*)/i', $open, $match) ? strtolower($match[1]) : null;
    }
}
