<?php

namespace App\Filament\Support;

use App\Domain\Content\HtmlSanitizer;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;

/**
 * Rich text saved from the panel: cleaned to the storefront's allow list
 * (App\Domain\Content\HtmlSanitizer), and every h2 and h3 given an anchor
 * (id) so the table of contents and links like #m3 keep working. An id the
 * author wrote is kept; a heading without one gets its text as a slug,
 * numbered when two headings read the same.
 */
final class RichText
{
    public static function clean(mixed $html): ?string
    {
        if (! is_string($html)) {
            return null;
        }

        $clean = app(HtmlSanitizer::class)->clean($html);

        $empty = trim(html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5), " \t\n\r\0\x0B\u{A0}") === ''
            && ! preg_match('/<(img|svg|video|iframe|hr|table)\b/i', $clean);

        return $empty ? null : self::captionTables(self::anchorHeadings($clean));
    }

    /**
     * Cleans the rich text of every language of a translatable value.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public static function cleanTranslations(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $locale => $html) {
            $values[$locale] = is_string($html) ? self::clean($html) : $html;
        }

        return $values;
    }

    /**
     * A table the editor wrote has no caption (the editor's table has none),
     * so a screen reader would meet it unnamed: the nearest heading before it
     * becomes a visually hidden caption.
     */
    public static function captionTables(string $html): string
    {
        if (stripos($html, '<table') === false) {
            return $html;
        }

        $document = HTMLDocument::createEmpty();
        $body = $document->createElement('body');
        $document->appendChild($body);
        $body->innerHTML = $html;

        $changed = false;
        $heading = null;

        foreach ($body->querySelectorAll('h2, h3, table') as $element) {
            /** @var Element $element */
            if (strtolower($element->localName) !== 'table') {
                $heading = trim((string) $element->textContent);

                continue;
            }

            if ($heading === null || $heading === '' || $element->querySelector('caption') !== null) {
                continue;
            }

            $caption = $document->createElement('caption');
            $caption->setAttribute('class', 'visually-hidden');
            $caption->textContent = $heading;
            $element->insertBefore($caption, $element->firstChild);
            $changed = true;
        }

        return $changed ? $body->innerHTML : $html;
    }

    public static function anchorHeadings(string $html): string
    {
        if (stripos($html, '<h2') === false && stripos($html, '<h3') === false) {
            return $html;
        }

        $document = HTMLDocument::createEmpty();
        $body = $document->createElement('body');
        $document->appendChild($body);
        $body->innerHTML = $html;

        $taken = [];

        foreach ($body->querySelectorAll('[id]') as $element) {
            $taken[$element->getAttribute('id')] = true;
        }

        $changed = false;

        foreach ($body->querySelectorAll('h2, h3') as $heading) {
            /** @var Element $heading */
            if (filled($heading->getAttribute('id'))) {
                continue;
            }

            $base = Str::slug((string) $heading->textContent, '-', 'tr') ?: 'bolum';
            $id = $base;

            for ($number = 2; isset($taken[$id]); $number++) {
                $id = "{$base}-{$number}";
            }

            $heading->setAttribute('id', $id);
            $taken[$id] = true;
            $changed = true;
        }

        return $changed ? $body->innerHTML : $html;
    }
}
