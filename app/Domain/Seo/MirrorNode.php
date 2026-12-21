<?php

namespace App\Domain\Seo;

use Dom\Comment;
use Dom\Element;
use Dom\Node;
use Dom\Text;

/**
 * One node of the page tree the Markdown mirror reads (design-system
 * src/markup.py › _Node): an element ("el") with its lowercase tag,
 * attributes and children, a text ("text") or a comment ("comment").
 * MarkdownMirror renames and flattens nodes while it reads (a lazy
 * section's <noscript> copy, a product form read as content), so the DOM
 * is copied into these plain objects first.
 */
final class MirrorNode
{
    /**
     * @param  array<string, string>  $attrs  name => value ("" for a boolean attribute)
     * @param  list<MirrorNode>  $children
     */
    public function __construct(
        public string $kind,
        public string $tag = '',
        public array $attrs = [],
        public array $children = [],
        public string $text = '',
    ) {}

    /** The subtree of a DOM node; null for nodes the mirror never sees (processing instructions). */
    public static function fromDom(Node $node): ?self
    {
        if ($node instanceof Text) {
            return new self('text', text: $node->data);
        }

        if ($node instanceof Comment) {
            return new self('comment', text: $node->data);
        }

        if (! $node instanceof Element) {
            return null;
        }

        $attrs = [];

        foreach ($node->attributes as $attribute) {
            $attrs[strtolower($attribute->name)] ??= $attribute->value;
        }

        $children = [];

        foreach ($node->childNodes as $child) {
            if (($copy = self::fromDom($child)) !== null) {
                $children[] = $copy;
            }
        }

        return new self('el', strtolower($node->localName), $attrs, $children);
    }

    public function isElement(): bool
    {
        return $this->kind === 'el';
    }

    public function attr(string $name): ?string
    {
        return $this->attrs[$name] ?? null;
    }

    /** A boolean attribute (hidden, data-lazy) is there, with or without a value. */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->attrs);
    }
}
