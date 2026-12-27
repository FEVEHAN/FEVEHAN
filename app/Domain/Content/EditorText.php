<?php

namespace App\Domain\Content;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;

/**
 * Texts the panel writes in one rich editor and the store keeps in parts: a
 * category's guide (an introduction and its sections), questions and answers,
 * a list of lines. The parts are joined into one text for the editor, each
 * under a second-level heading, and taken apart again when it is saved, so
 * the storefront's table of contents, anchors and FAQ schema read what they
 * always did. Nothing is dropped on the way: what stands before the first
 * heading and a heading without a text are both handed back.
 *
 * It also reads a value written before there was an editor (plain text, a
 * blank line between paragraphs) as HTML.
 */
final class EditorText
{
    /** Elements that make a stored value HTML rather than plain text. */
    private const MARKUP = '/<\/?(?:p|br|ul|ol|li|h[2-6]|div|table|blockquote|strong|b|em|i|u|s|a|span|hr)\b[^<>]*>/i';

    private const BLOCKS = ['p', 'li', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'div', 'ul', 'ol', 'table', 'tr', 'hr'];

    public static function isHtml(?string $text): bool
    {
        return $text !== null && preg_match(self::MARKUP, $text) === 1;
    }

    /** Plain text as paragraphs (a blank line starts one, a line break stays); HTML as it is. */
    public static function html(?string $text): string
    {
        $text = trim((string) $text);

        if ($text === '' || self::isHtml($text)) {
            return $text;
        }

        return implode('', array_map(
            fn (string $paragraph): string => '<p>'.preg_replace('/\R/u', '<br>', e(trim($paragraph))).'</p>',
            array_filter(preg_split('/\R\h*\R\s*/u', $text) ?: [], fn (string $paragraph): bool => trim($paragraph) !== ''),
        ));
    }

    /**
     * The words of a text, block by block, without markup.
     *
     * @return list<string>
     */
    public static function lines(?string $text): array
    {
        $html = self::html($text);

        if ($html === '') {
            return [];
        }

        $lines = [''];
        self::collect(self::body($html), $lines);

        return array_values(array_filter(
            array_map(fn (string $line): string => trim((string) preg_replace('/[ \t\r\f]+/', ' ', $line), " \t\n\r"), $lines),
            fn (string $line): bool => trim($line, " \t\n\r\u{A0}") !== '',
        ));
    }

    /** The words of a text in one line: a meta description, structured data. */
    public static function plain(?string $text): string
    {
        return trim((string) preg_replace('/[ \t\r\n]+/', ' ', implode(' ', self::lines($text))));
    }

    /** Lines as one text: a bullet list, or paragraphs. */
    public static function fromLines(mixed $lines, bool $bullets): string
    {
        $lines = array_filter(array_map(fn (mixed $line): string => trim((string) $line), is_array($lines) ? $lines : []), fn (string $line): bool => $line !== '');

        if ($lines === []) {
            return '';
        }

        return $bullets
            ? '<ul>'.implode('', array_map(fn (string $line): string => '<li><p>'.e($line).'</p></li>', $lines)).'</ul>'
            : implode('', array_map(fn (string $line): string => '<p>'.e($line).'</p>', $lines));
    }

    /**
     * An introduction and its sections as one text.
     *
     * @param  mixed  $sections  [{id, title, html}, …]
     */
    public static function join(?string $intro, mixed $sections): string
    {
        $html = self::html($intro);

        foreach (is_array($sections) ? $sections : [] as $section) {
            $id = trim((string) data_get($section, 'id', ''));
            $html .= '<h2'.($id === '' ? '' : ' id="'.e($id).'"').'>'.e(trim((string) data_get($section, 'title', ''))).'</h2>'
                .self::html((string) data_get($section, 'html', ''));
        }

        return self::packCaptions($html);
    }

    /**
     * One text taken apart at its second-level headings.
     *
     * @return array{intro: string, sections: list<array{id: string, title: string, html: string}>}
     */
    public static function split(?string $text): array
    {
        $html = self::html($text);
        $intro = '';
        $sections = [];

        if ($html === '') {
            return ['intro' => '', 'sections' => []];
        }

        $body = self::body($html);
        $document = $body->ownerDocument;
        self::unpackCaptions($document, $body);

        foreach (iterator_to_array($body->childNodes) as $node) {
            if ($node instanceof Element && $node->localName === 'h2') {
                $title = trim((string) preg_replace('/[ \t\r\n]+/', ' ', (string) $node->textContent));

                if ($title !== '') {
                    $sections[] = ['id' => trim((string) $node->getAttribute('id')), 'title' => $title, 'html' => ''];
                }

                continue;
            }

            $part = self::source($document, $node);

            if ($sections === []) {
                $intro .= $part;
            } else {
                $sections[array_key_last($sections)]['html'] .= $part;
            }
        }

        return ['intro' => trim($intro), 'sections' => array_map(fn (array $section): array => [...$section, 'html' => trim($section['html'])], $sections)];
    }

    /**
     * The editor has no place for a table's hidden caption and would show its
     * words inside the first column: the table carries them in data-label
     * while it is edited.
     */
    private static function packCaptions(string $html): string
    {
        if (stripos($html, '<caption') === false) {
            return $html;
        }

        $body = self::body($html);

        foreach ($body->querySelectorAll('table > caption.visually-hidden') as $caption) {
            if ($caption->firstElementChild === null && $caption->parentNode instanceof Element) {
                $caption->parentNode->setAttribute('data-label', trim((string) $caption->textContent));
                $caption->remove();
            }
        }

        return $body->innerHTML;
    }

    private static function unpackCaptions(HTMLDocument $document, Element $body): void
    {
        foreach ($body->querySelectorAll('table[data-label]') as $table) {
            $words = trim((string) $table->getAttribute('data-label'));
            $table->removeAttribute('data-label');

            if ($words !== '' && $table->querySelector('caption') === null) {
                $caption = $document->createElement('caption');
                $caption->setAttribute('class', 'visually-hidden');
                $caption->textContent = $words;
                $table->insertBefore($caption, $table->firstChild);
            }
        }
    }

    private static function body(string $html): Element
    {
        $document = HTMLDocument::createEmpty();
        $body = $document->createElement('body');
        $document->appendChild($body);
        $body->innerHTML = $html;

        return $body;
    }

    private static function source(HTMLDocument $document, Node $node): string
    {
        $holder = $document->createElement('div');
        $holder->appendChild($node->cloneNode(true));

        return $holder->innerHTML;
    }

    /** @param  list<string>  $lines */
    private static function collect(Node $node, array &$lines): void
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof Element) {
                $lines[array_key_last($lines)] .= preg_replace('/\s*\n\s*/', ' ', (string) $child->textContent);

                continue;
            }

            if ($child->localName === 'br') {
                $lines[array_key_last($lines)] .= "\n";

                continue;
            }

            $block = in_array($child->localName, self::BLOCKS, true);

            if ($block) {
                $lines[] = '';
            } elseif (in_array($child->localName, ['td', 'th'], true)) {
                $lines[array_key_last($lines)] .= ' ';
            }

            self::collect($child, $lines);

            if ($block) {
                $lines[] = '';
            }
        }
    }
}
