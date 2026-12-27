<?php

namespace App\Domain\Content;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Tells a text that changed from one that is only written another way. The
 * panel's editor writes markup in its own form: no line break between two
 * blocks, a paragraph inside every list item, attributes in its own order,
 * an anchor on every h2 and h3. A text that came another way (an import, a
 * seed) says the same in another form, so a form saved untouched would
 * otherwise rewrite it, move its "updated" time and log a change nobody
 * made (App\Observers\UnchangedValueObserver).
 */
final class MarkupForm
{
    /** Elements that start a line of their own: white space next to them shows nothing. */
    private const BLOCKS = [
        'address', 'article', 'aside', 'blockquote', 'caption', 'dd', 'details', 'div', 'dl', 'dt', 'figcaption', 'figure',
        'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li', 'ol', 'p', 'pre', 'section', 'summary', 'table',
        'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul',
    ];

    /** Whether two texts say the same: they differ at most in how their markup is written. */
    public static function same(string $stored, string $new): bool
    {
        return $stored === $new || self::settled($stored) === self::settled($new);
    }

    /** A text in one form: what two texts that say the same both come to. */
    private static function settled(string $html): string
    {
        $document = HTMLDocument::createEmpty();
        $body = $document->createElement('body');
        $document->appendChild($body);
        $body->innerHTML = HeadingAnchors::add($html);

        self::settle($body);

        return $body->innerHTML;
    }

    private static function settle(Element $element): void
    {
        foreach (iterator_to_array($element->childNodes) as $child) {
            if ($child instanceof Text && trim((string) $child->textContent) === '' && self::besideBlock($child)) {
                $child->remove();
            }
        }

        if ($element->localName === 'li') {
            self::unwrapOnlyParagraph($element);
        }

        $attributes = [];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
            $element->removeAttribute($attribute->name);
        }

        ksort($attributes);

        foreach ($attributes as $name => $value) {
            $element->setAttribute($name, $value);
        }

        foreach (iterator_to_array($element->children) as $child) {
            self::settle($child);
        }
    }

    /** White space with a block (or nothing) on both sides: between two blocks, or at an edge of their parent. */
    private static function besideBlock(Text $space): bool
    {
        return self::isBlockOrEdge($space->previousSibling) && self::isBlockOrEdge($space->nextSibling)
            && ($space->previousSibling !== null || $space->nextSibling !== null);
    }

    private static function isBlockOrEdge(?Node $node): bool
    {
        return $node === null || ($node instanceof Element && in_array($node->localName, self::BLOCKS, true));
    }

    /** A list item holding one plain paragraph and nothing else reads as the item itself. */
    private static function unwrapOnlyParagraph(Element $item): void
    {
        $paragraph = $item->firstElementChild;

        if ($paragraph === null || $paragraph->localName !== 'p' || $item->childNodes->length !== 1 || $paragraph->attributes->length !== 0) {
            return;
        }

        while ($paragraph->firstChild !== null) {
            $item->insertBefore($paragraph->firstChild, $paragraph);
        }

        $paragraph->remove();
    }
}
