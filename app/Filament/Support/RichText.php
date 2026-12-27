<?php

namespace App\Filament\Support;

use App\Domain\Content\HeadingAnchors;
use App\Domain\Content\HtmlSanitizer;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;

/**
 * Rich text saved from the panel: cleaned to the storefront's allow list
 * (App\Domain\Content\HtmlSanitizer), and every h2 and h3 given an anchor
 * (id) so the table of contents and links like #m3 keep working
 * (App\Domain\Content\HeadingAnchors).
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

        return $empty ? null : self::stored(self::captionTables(self::anchorHeadings($clean)));
    }

    /**
     * The stored form of two things the editor and the cleaner write another
     * way: a no-break space is the character (not the entity) and an icon's
     * <use> closes itself, so an untouched save changes nothing.
     */
    private static function stored(string $html): string
    {
        return str_replace(['&nbsp;', '></use>'], ["\u{A0}", '/>'], $html);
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
     * becomes a visually hidden caption. The editor in turn has no place for
     * a caption or a head: opened again, the caption's words fall out in front
     * of the table and the heading row joins the body. Both are put right
     * here, as are the roles of the head and the body, so a table reads the
     * same after every save.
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

            $changed = self::restoreCaption($document, $element, $heading) || $changed;
            $changed = self::headRows($document, $element) || $changed;
            $changed = self::groupRoles($element) || $changed;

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

    /**
     * The caption's words standing as bare text right before the table
     * ("Ölçüler<table>") go back into a caption. Words that only repeat the
     * caption or the heading above, once per earlier save, are dropped.
     */
    private static function restoreCaption(HTMLDocument $document, Element $table, ?string $heading): bool
    {
        $before = $table->previousSibling;
        $words = $before instanceof Text ? trim((string) $before->textContent) : '';

        if (! $before instanceof Text || $words === '') {
            return false;
        }

        $caption = $table->querySelector('caption');
        $name = trim((string) ($caption?->textContent ?? $heading));
        $repeats = $name !== '' && preg_match('/^(?:'.preg_quote($name, '/').'\s*)+$/u', $words) === 1;

        if ($caption !== null && ! $repeats) {
            return false;
        }

        if ($caption === null && ! $repeats) {
            $caption = $document->createElement('caption');
            $caption->setAttribute('class', 'visually-hidden');
            $caption->textContent = $words;
            $table->insertBefore($caption, $table->firstChild);
        }

        $before->remove();

        return true;
    }

    /**
     * A table that names its roles (the stacked table of the design system)
     * names them on its head and body too; the editor keeps the role of a
     * row and a cell but has no place for these two.
     */
    private static function groupRoles(Element $table): bool
    {
        if ($table->getAttribute('role') !== 'table') {
            return false;
        }

        $changed = false;

        foreach ($table->querySelectorAll('thead, tbody') as $group) {
            if (! $group->hasAttribute('role')) {
                $group->setAttribute('role', 'rowgroup');
                $changed = true;
            }
        }

        return $changed;
    }

    /** The leading rows made only of column headings go back into a <thead>. */
    private static function headRows(HTMLDocument $document, Element $table): bool
    {
        $body = $table->querySelector('tbody');

        if ($body === null || $table->querySelector('thead') !== null) {
            return false;
        }

        $rows = [];

        foreach ($body->children as $row) {
            $cells = iterator_to_array($row->children);
            $heads = array_filter($cells, fn (Element $cell): bool => strtolower($cell->localName) === 'th' && $cell->getAttribute('scope') === 'col');

            if ($cells === [] || count($heads) !== count($cells)) {
                break;
            }

            $rows[] = $row;
        }

        if ($rows === [] || count($rows) === $body->children->length) {
            return false;
        }

        $head = $document->createElement('thead');
        $table->insertBefore($head, $body);

        foreach ($rows as $row) {
            $head->appendChild($row);
        }

        return true;
    }

    public static function anchorHeadings(string $html): string
    {
        return HeadingAnchors::add($html);
    }
}
