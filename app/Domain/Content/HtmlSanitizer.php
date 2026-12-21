<?php

namespace App\Domain\Content;

use Dom\Attr;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Support\HtmlString;

/**
 * Cleans rich text written in the admin panel (the Page bodies: legal texts,
 * editable pages) to an allow list before it reaches a page: the store's own
 * markup survives (headings, lists, tables with their roles and data-label,
 * the design system's classes, alerts, badges, buttons that open a dialog or
 * copy a value, the sprite icons, the shortcuts switch), everything that can
 * run code does not.
 *
 * Parsed with the HTML5 parser (Dom\HTMLDocument, the way a browser reads
 * it) and written back from the tree, so the result is always well formed
 * and cannot close the page's own elements. Unknown elements are unwrapped
 * (their text stays); script, style, embedded content, forms and every
 * foreign element but <svg><use> are removed with their content; event
 * handlers, style, and javascript:, vbscript: or data: addresses never pass.
 *
 * The panel cleans a body when it is saved; the pages clean it again when
 * they show it (App\Http\Controllers\Content\LegalController), so a text that
 * reached the database another way is safe too.
 */
final class HtmlSanitizer
{
    private const HTML = 'http://www.w3.org/1999/xhtml';

    private const SVG = 'http://www.w3.org/2000/svg';

    /** Elements kept, with the attributes they may carry besides the global ones. */
    private const ELEMENTS = [
        'a' => ['href', 'rel', 'target', 'download', 'hreflang', 'type'],
        'abbr' => [],
        'address' => [],
        'aside' => [],
        'b' => [],
        'blockquote' => ['cite'],
        'br' => [],
        'button' => ['type', 'command', 'commandfor', 'popovertarget', 'popovertargetaction', 'disabled'],
        'caption' => [],
        'cite' => [],
        'code' => [],
        'col' => ['span'],
        'colgroup' => ['span'],
        'dd' => [],
        'del' => ['datetime'],
        'details' => ['open', 'name'],
        'dfn' => [],
        'div' => [],
        'dl' => [],
        'dt' => [],
        'em' => [],
        'figcaption' => [],
        'figure' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'h5' => [],
        'h6' => [],
        'hr' => [],
        'i' => [],
        'img' => ['src', 'alt', 'width', 'height', 'loading', 'decoding'],
        'input' => ['type', 'name', 'value', 'checked', 'disabled'],
        'ins' => ['datetime'],
        'kbd' => [],
        'label' => ['for'],
        'li' => ['value'],
        'mark' => [],
        'ol' => ['start', 'reversed', 'type'],
        'p' => [],
        'q' => ['cite'],
        's' => [],
        'samp' => [],
        'section' => [],
        'small' => [],
        'span' => [],
        'strong' => [],
        'sub' => [],
        'summary' => [],
        'sup' => [],
        'table' => [],
        'tbody' => [],
        'td' => ['colspan', 'rowspan', 'headers'],
        'tfoot' => [],
        'th' => ['colspan', 'rowspan', 'headers', 'scope', 'abbr'],
        'thead' => [],
        'time' => ['datetime'],
        'tr' => [],
        'u' => [],
        'ul' => [],
        'var' => [],
        'wbr' => [],
    ];

    /** SVG elements kept: an icon from the sprite (<svg class="icon"><use href="/assets/icons.svg#…">). */
    private const SVG_ELEMENTS = [
        'svg' => ['viewBox', 'width', 'height', 'focusable', 'aria-hidden'],
        'use' => ['href'],
    ];

    /** Removed together with everything inside them. */
    private const REMOVED = [
        'applet', 'audio', 'base', 'canvas', 'dialog', 'embed', 'fieldset', 'form', 'frame', 'frameset', 'head', 'iframe',
        'link', 'map', 'meta', 'noembed', 'noframes', 'noscript', 'object', 'option', 'optgroup', 'picture', 'portal',
        'script', 'search', 'select', 'slot', 'source', 'style', 'template', 'textarea', 'title', 'track', 'video', 'xmp',
    ];

    /** Attributes every kept element may carry (plus aria-* and data-*). */
    private const GLOBAL = ['class', 'id', 'role', 'title', 'lang', 'dir', 'translate', 'hidden', 'tabindex'];

    /** Attributes that hold an address. */
    private const URLS = ['href', 'src', 'cite'];

    /** Schemes an address may use; relative addresses and fragments always pass. */
    private const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** Input types a text may hold (a setting switch, a choice). */
    private const INPUT_TYPES = ['checkbox', 'radio'];

    /** Attributes written without a value when empty (hidden, not hidden=""). */
    private const EMPTY_ATTRIBUTE = '/(\s[a-zA-Z_:][-a-zA-Z0-9_:.]*)=""/';

    /**
     * The cleaned HTML of a rich text (an empty string for none).
     */
    public function clean(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        $document = HTMLDocument::createEmpty();
        $body = $document->createElement('body');
        $document->appendChild($body);
        $body->innerHTML = $html;

        $this->cleanChildren($body);

        return (string) preg_replace_callback(
            '/<[a-zA-Z][a-zA-Z0-9-]*\s[^<>]*>/',
            fn (array $tag): string => (string) preg_replace(self::EMPTY_ATTRIBUTE, '$1', $tag[0]),
            $body->innerHTML,
        );
    }

    /**
     * The cleaned rich text, ready for {{ }} in a view.
     */
    public function html(?string $html): HtmlString
    {
        return new HtmlString($this->clean($html));
    }

    private function cleanChildren(Node $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            $this->cleanNode($node);
        }
    }

    private function cleanNode(Node $node): void
    {
        if ($node instanceof Text) {
            return;
        }

        if (! $node instanceof Element) {
            $node->parentNode?->removeChild($node);

            return;
        }

        $name = strtolower($node->localName);

        if ($node->namespaceURI === self::SVG) {
            $this->cleanSvg($node, $node->localName);

            return;
        }

        if ($node->namespaceURI !== self::HTML || in_array($name, self::REMOVED, true)) {
            $node->remove();

            return;
        }

        if (! array_key_exists($name, self::ELEMENTS)) {
            $this->cleanChildren($node);
            $node->replaceWith(...iterator_to_array($node->childNodes));

            return;
        }

        if ($name === 'input' && ! in_array(strtolower((string) $node->getAttribute('type')), self::INPUT_TYPES, true)) {
            $node->remove();

            return;
        }

        $this->cleanAttributes($node, self::ELEMENTS[$name]);
        $this->adjust($node, $name);
        $this->cleanChildren($node);
    }

    /**
     * An icon from the sprite stays; every other SVG element (scripts,
     * foreignObject, animations) goes with its content.
     */
    private function cleanSvg(Element $node, string $name): void
    {
        $parent = $node->parentNode;
        $allowed = match ($name) {
            'svg' => ! $parent instanceof Element || $parent->namespaceURI !== self::SVG,
            'use' => $parent instanceof Element && $parent->localName === 'svg',
            default => false,
        };

        if (! $allowed) {
            $node->remove();

            return;
        }

        foreach (iterator_to_array($node->attributes, false) as $attribute) {
            /** @var Attr $attribute */
            $keep = in_array($attribute->localName, self::SVG_ELEMENTS[$name], true)
                || ($name === 'svg' && in_array($attribute->localName, ['class', 'role', 'aria-label'], true));

            if ($name === 'use' && $keep) {
                $keep = $this->isSpriteReference($attribute->value);
            }

            if (! $keep) {
                $node->removeAttributeNode($attribute);
            }
        }

        if ($name === 'use') {
            foreach (iterator_to_array($node->childNodes) as $child) {
                $node->removeChild($child);
            }

            return;
        }

        $this->cleanChildren($node);
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function cleanAttributes(Element $node, array $allowed): void
    {
        foreach (iterator_to_array($node->attributes, false) as $attribute) {
            /** @var Attr $attribute */
            $name = strtolower($attribute->name);
            $keep = $attribute->namespaceURI === null
                && (in_array($name, $allowed, true)
                    || in_array($name, self::GLOBAL, true)
                    || preg_match('/^(aria|data)-[a-z0-9][a-z0-9_.-]*$/', $name) === 1);

            if ($keep && in_array($name, self::URLS, true)) {
                $keep = $this->isSafeUrl($attribute->value);
            }

            if ($keep && $this->hasScript($attribute->value)) {
                $keep = false;
            }

            if (! $keep) {
                $node->removeAttributeNode($attribute);
            }
        }
    }

    /**
     * Element rules beyond the allow list: a button only acts on the page
     * (no form to submit), a link that opens a new tab gets rel="noopener".
     */
    private function adjust(Element $node, string $name): void
    {
        if ($name === 'button') {
            $node->setAttribute('type', 'button');
        }

        if ($name === 'a' && $node->hasAttribute('target')) {
            if (strtolower((string) $node->getAttribute('target')) !== '_blank') {
                $node->removeAttribute('target');

                return;
            }

            $rel = preg_split('/\s+/', strtolower(trim((string) $node->getAttribute('rel'))), flags: PREG_SPLIT_NO_EMPTY) ?: [];

            if (! in_array('noopener', $rel, true)) {
                $node->setAttribute('rel', implode(' ', [...$rel, 'noopener']));
            }
        }
    }

    /**
     * A relative address, a fragment or one of the allowed schemes.
     */
    private function isSafeUrl(string $value): bool
    {
        $url = $this->compact($value);

        if ($url === '' || preg_match('/^[a-z][a-z0-9+.-]*:/', $url, $match) !== 1) {
            return true;
        }

        return in_array(rtrim($match[0], ':'), self::SCHEMES, true);
    }

    /**
     * A sprite icon: a fragment or a same-site path with a fragment, no scheme.
     */
    private function isSpriteReference(string $value): bool
    {
        $url = $this->compact($value);

        return str_contains($url, '#')
            && preg_match('/^[a-z][a-z0-9+.-]*:/', $url) !== 1
            && ! str_starts_with($url, '//');
    }

    /** Any attribute value that would run as an address of script. */
    private function hasScript(string $value): bool
    {
        return preg_match('/^(javascript|vbscript|data):/', $this->compact($value)) === 1;
    }

    /** The value as a browser reads an address: no control characters or spaces, lower case. */
    private function compact(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $value));
    }
}
