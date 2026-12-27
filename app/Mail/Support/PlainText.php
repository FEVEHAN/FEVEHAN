<?php

namespace App\Mail\Support;

use Illuminate\Support\HtmlString;

/**
 * The plain-text part of an e-mail (design-system/src/markup.py ›
 * email_text): the HTML e-mail read as text. Headings and paragraphs are
 * blocks, table rows read "label: value" (the colon as the e-mail's
 * language writes it), links "label (url)", a phone
 * link only its number. Same content as the HTML, so the two never drift.
 */
final class PlainText
{
    /** Python's [ \t\n\r\f\v]: no no-break space (amounts keep theirs). */
    private const WHITESPACE = '/[ \t\n\r\f\x0B]+/';

    /** A cell that is only a link: "1 (https://…)". */
    private const LINK_CELL = '/^.+ \((?:https?|mailto|tel):[^)]+\)$/u';

    /**
     * Render an e-mail's HTML view with the text view's data and return its
     * text (the text views call this with get_defined_vars()).
     *
     * @param  array<string, mixed>  $data
     */
    public static function render(string $view, array $data): HtmlString
    {
        $data = array_filter($data, fn (mixed $value, int|string $key): bool => ! str_starts_with((string) $key, '__'), ARRAY_FILTER_USE_BOTH);

        return new HtmlString(self::fromHtml(view($view, $data)->render()));
    }

    public static function fromHtml(string $document): string
    {
        $text = preg_match('/<body[^>]*>(.*)<\/body>/s', $document, $body) ? $body[1] : $document;
        $text = (string) preg_replace('/<!--.*?-->/s', '', $text);
        /* The preheader and its filler. */
        $text = (string) preg_replace('/<div style="display:none.*?<\/div>/s', '', $text);
        $text = (string) preg_replace(self::WHITESPACE, ' ', $text);
        $text = (string) preg_replace_callback('/<a [^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/s', self::anchor(...), $text);
        $text = (string) preg_replace('/<img [^>]*>/', '', $text);
        $text = (string) preg_replace('/<br\s*\/?>/', "\n", $text);
        $text = (string) preg_replace('/<li[^>]*>\s*/', "\n- ", $text);
        $text = (string) preg_replace('/<\/(p|h1|h2|h3|ul|ol|table)>/', "\n\n", $text);
        $text = (string) preg_replace('/<\/tr>/', "\n", $text);
        $text = (string) preg_replace('/<\/t[dh]>\s*<t[dh][^>]*>/', "\t", $text);
        $text = (string) preg_replace('/<[^>]+>/', '', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\u{034F}", "\u{200C}"], '', $text);

        $lines = [];
        /* What the e-mail's language puts between a label and its value: ": ", French " : ". */
        $between = labelled('', '');

        foreach (explode("\n", $text) as $line) {
            $cells = array_values(array_filter(
                array_map(fn (string $cell): string => self::trimCell((string) preg_replace(self::WHITESPACE, ' ', $cell)), explode("\t", $line)),
                fn (string $cell): bool => $cell !== '',
            ));

            /* Links side by side (the 1–5 score buttons) read one per line. */
            if (count($cells) > 1 && array_all($cells, fn (string $cell): bool => preg_match(self::LINK_CELL, $cell) === 1)) {
                array_push($lines, ...$cells);
            } else {
                $lines[] = implode($between, $cells);
            }
        }

        $out = [];
        $blank = false;

        foreach ($lines as $line) {
            if ($line === '') {
                $blank = $out !== [];

                continue;
            }

            if ($blank) {
                $out[] = '';
            }

            $out[] = $line;
            $blank = false;
        }

        return implode("\n", $out)."\n";
    }

    /** @param  array<int, string>  $match */
    private static function anchor(array $match): string
    {
        [, $href, $label] = $match;
        $visible = (string) preg_replace('/<[^>]+>/', '', $label);

        /* An image link (the logo): its alt text. */
        if (trim($visible) === '') {
            $label = preg_match('/alt="([^"]*)"/', $label, $alt) ? $alt[1] : '';
            $visible = $label;
        }

        /* A phone number is its own link: the mail app links it. */
        $digits = (string) preg_replace('/\D/', '', $visible);

        if (str_starts_with($href, 'tel:') && strlen($digits) >= 10
            && substr($digits, -10) === substr((string) preg_replace('/\D/', '', $href), -10)) {
            return $label;
        }

        return trim($label) !== '' ? $label.' ('.$href.')' : $href;
    }

    /** strip(" \u00a0"): spaces and no-break spaces, never other bytes. */
    private static function trimCell(string $cell): string
    {
        return (string) preg_replace('/^[ \x{00A0}]+|[ \x{00A0}]+$/u', '', $cell);
    }
}
