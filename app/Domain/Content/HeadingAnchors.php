<?php

namespace App\Domain\Content;

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;

/**
 * The anchors (ids) of a text's h2 and h3 headings: the table of contents
 * and links like #m3 point at them. An id the author wrote is kept; a
 * heading without one gets its text as a slug, numbered when two headings
 * read the same. The panel writes them when a text is saved
 * (App\Filament\Support\RichText); an article page adds them as it draws a
 * text that came another way (an import, a seed), so its table of contents
 * never depends on who wrote the row (Blog\ArticleBody).
 */
final class HeadingAnchors
{
    public static function add(string $html): string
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
