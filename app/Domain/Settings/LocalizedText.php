<?php

namespace App\Domain\Settings;

/**
 * A text the panel stores per language ({"tr": …, "en": …}) as the page's
 * language shows it: the page's language when it has a text, Turkish
 * otherwise. A plain string is returned as it is.
 */
final class LocalizedText
{
    public static function of(mixed $value, ?string $locale = null): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        $locale ??= app()->getLocale();

        return (string) (($value[$locale] ?? null) ?: ($value['tr'] ?? ''));
    }
}
