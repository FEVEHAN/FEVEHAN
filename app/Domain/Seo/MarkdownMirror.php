<?php

namespace App\Domain\Seo;

use Closure;
use Dom\HTMLDocument;

/**
 * The Markdown mirror of a rendered page (docs/20-architecture/20-seo-geo.md,
 * decision 0044): the page's main content as plain Markdown, for AI
 * assistants and search tools, at the page's address plus index.md.
 *
 * A line-for-line port of design-system/src/mirror.py (Writer, _skipped,
 * _unlazy, markdown()), so the Laravel mirror and templates/<page>.md agree:
 *
 * - Left out: SKIP_TAGS (scripts, forms, buttons, navigation, media …),
 *   hidden and aria-hidden parts, SKIP_CLASSES (buy box, gallery, filters,
 *   breadcrumb, pagination …), a form's success message and a step form's
 *   live summary.
 * - Read as content: a section loaded on scroll ([data-lazy]) through its
 *   <noscript> copy, and the product page's "Birlikte Alın" form
 *   (OPEN_FORMS), whose rows are labels.
 * - Parts a component sets apart with layout get " · " between them (a
 *   space after a sentence), so words never run together.
 * - Headings keep their level; an accordion question (summary) is one level
 *   below the heading it follows; lists, tables (a th/td table as key–value
 *   lines), definition lists and quotes become their Markdown forms.
 * - The page's h1 is the document title, then "> description" and
 *   "Kaynak: <canonical>" (the caller writes "Source:" on English pages).
 *
 * Links: the caller's resolver answers (href, text) with the public address
 * or null (text without a link; an action button with no public page is
 * dropped). In Laravel the hrefs are real addresses (MirrorLinks); the
 * design system's Links class maps its template links instead.
 *
 * Parsed with PHP's HTML5 parser (Dom\HTMLDocument); whitespace is the
 * Python rules: WS is ASCII whitespace (a no-break space inside "1.250,00 TL"
 * stays), strip() and isspace() are Python's Unicode whitespace.
 */
final class MarkdownMirror
{
    public const SKIP_TAGS = [
        'script', 'style', 'svg', 'button', 'form', 'dialog', 'template', 'noscript', 'nav', 'select',
        'input', 'textarea', 'label', 'iframe', 'video', 'audio', 'picture', 'img', 'progress', 'meter',
    ];

    public const SKIP_CLASSES = [
        'visually-hidden', 'js-only', 'buy-box', 'sticky-buy', 'scroller__controls', 'gallery', 'toolbar',
        'load-more', 'facet', 'applied-filters', 'share', 'wishlist', 'breadcrumb', 'pagination', 'skip-link',
        'quantity', 'toc', 'no-print', 'product-card__notify',
        'gift-card-summary',    // the gift card form's live summary ("Henüz yazılmadı")
        'box-slot--empty',      // the set builder's empty place ("3. Ürün")
    ];

    /** Component blocks whose every element (block__part) is skipped too. */
    public const SKIP_ELEMENTS_OF = ['buy-box'];

    public const OPEN_FORMS = ['bundle__form'];

    public const BLOCKS = [
        'p', 'div', 'section', 'article', 'header', 'footer', 'aside', 'main', 'figure', 'figcaption', 'blockquote',
        'details', 'summary', 'dl', 'address', 'fieldset', 'hgroup', 'search',
    ];

    /** Elements that flow inside a line of text; any other element is a block of its own. */
    public const INLINE = [
        'a', 'abbr', 'b', 'bdi', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'i', 'ins', 'kbd', 'mark', 'q',
        's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr',
    ];

    /** Where two parts of a component meet without a space, the mirror puts this between them. */
    public const SEP = ' · ';

    private const ENDS_SENTENCE = ['.', '?', '!', ':', ';', '…'];

    private const STARTS_ATTACHED = ['·', ',', '.', ';', ':', ')', '’', '~~'];

    /** ASCII whitespace (Python's [ \t\n\r\f\v]): a no-break space is a character, not a gap. */
    private const WS = '/[ \t\n\r\f\x0B]+/';

    /** Python's str.isspace() characters (strip(), split() and isspace() use them). */
    private const SPACE = '\t\n\x0B\f\r\x1C-\x1F \x{85}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}';

    private const WORDISH_END = '/[\p{L}\p{N}_)\]”’%*`~]$/u';

    private const WORDISH_START = '/^[\p{L}\p{N}_\[(“*`~+−–#@%]/u';

    /** @var list<string> */
    private array $out = [];

    /** The last heading's level (the page's h1 to start). */
    private int $level = 1;

    /**
     * @param  Closure(string, string): ?string  $link  (href, link text) → public address or null
     */
    private function __construct(private readonly Closure $link) {}

    /**
     * Main content of a rendered page as Markdown (mirror.py › markdown()).
     *
     * @param  callable(string, string): ?string  $link
     */
    public static function markdown(string|HTMLDocument $document, callable $link, string $canonical, string $title, string $description): string
    {
        $document = is_string($document) ? self::parse($document) : $document;
        $writer = new self(Closure::fromCallable($link));
        $main = $document->querySelector('main');

        if ($main !== null) {
            $tree = MirrorNode::fromDom($main);
            self::unlazy($tree);
            $writer->walk($tree);
        }

        $blocks = array_map(fn (string $block): string => html_entity_decode($block, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $writer->out);

        /* The page's h1 is the document title; without one, the <title> before " · ". */
        $h1 = null;

        foreach ($blocks as $index => $block) {
            if (str_starts_with($block, '# ')) {
                $h1 = $block;
                unset($blocks[$index]);
                break;
            }
        }

        $head = $h1 ?? '# '.explode(' · ', $title)[0];
        $intro = $description !== '' ? "> {$description}\n\nKaynak: <{$canonical}>" : "Kaynak: <{$canonical}>";
        $body = (string) preg_replace('/\n{3,}/', "\n\n", implode("\n\n", $blocks));

        return "{$head}\n\n{$intro}\n\n{$body}\n";
    }

    /** A whole page with the HTML5 parser; parse errors are the browser's to forgive. */
    public static function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    }

    /**
     * Inline content of a run of sibling nodes. Parts the page sets apart
     * with layout (blocks, BEM elements, two elements or words with no space
     * between them) get a separator, so words never run together.
     *
     * @param  list<MirrorNode>  $nodes
     */
    private function join(array $nodes): string
    {
        $out = '';
        $prev = null;       // "unit", "el" or "text": the last part written
        $prevBlock = false;
        $gap = false;       // whitespace since the last part

        foreach ($nodes as $node) {
            if ($node->kind === 'text') {
                $piece = (string) preg_replace(self::WS, ' ', $node->text);

                if (self::strip($piece) === '') {
                    $gap = $gap || $piece !== '';

                    continue;
                }

                $kind = 'text';
            } elseif ($node->isElement() && ! self::skipped($node)) {
                if ($node->tag === 'br') {
                    $out = rtrim($out, ' ')."  \n";
                    $gap = true;

                    continue;
                }

                $piece = $this->inline($node);

                if (self::strip($piece) === '') {
                    continue;
                }

                $kind = self::isUnit($node) ? 'unit' : 'el';
            } else {
                continue;
            }

            if (self::strip($out) !== '') {
                $glued = ! $gap && ! self::isSpace(mb_substr($out, -1)) && ! self::isSpace(mb_substr($piece, 0, 1));
                $apart = in_array('unit', [$kind, $prev], true) && ($kind === $prev || self::isBlock($node) || $prevBlock || $glued);
                $touching = $glued && preg_match(self::WORDISH_END, $out) === 1 && preg_match(self::WORDISH_START, $piece) === 1;

                if ($apart || $touching) {
                    $head = self::rstrip($out);
                    $body = self::lstrip($piece);

                    if (self::endsWithAny($head, self::ENDS_SENTENCE) || self::startsWithAny($body, self::STARTS_ATTACHED)) {
                        $out = $head.' '.$body;
                    } else {
                        $out = $head.self::SEP.$body;
                    }
                } elseif ($gap && ! self::isSpace(mb_substr($out, -1)) && ! self::isSpace(mb_substr($piece, 0, 1))) {
                    $out .= ' '.$piece;
                } else {
                    $out .= $piece;
                }
            } else {
                $out .= $piece;
            }

            $prev = $kind;
            $prevBlock = self::isBlock($node);
            $gap = self::isSpace(mb_substr($piece, -1));
        }

        return $out;
    }

    private function inline(MirrorNode $node): string
    {
        if ($node->kind === 'text') {
            return (string) preg_replace(self::WS, ' ', $node->text);
        }

        if (! $node->isElement() || self::skipped($node)) {
            return '';
        }

        if ($node->tag === 'br') {
            return "  \n";
        }

        $inner = $this->join($node->children);
        $trimmed = self::strip($inner);

        if (in_array($node->tag, ['strong', 'b'], true) && $trimmed !== '') {
            return "**{$trimmed}**";
        }

        if (in_array($node->tag, ['em', 'i'], true) && $trimmed !== '') {
            return "*{$trimmed}*";
        }

        if (in_array($node->tag, ['s', 'del'], true) && $trimmed !== '') {
            return "~~{$trimmed}~~";
        }

        if ($node->tag === 'code' && $trimmed !== '') {
            return "`{$trimmed}`";
        }

        if ($node->tag === 'a') {
            $url = ($this->link)($node->attr('href') ?? '', (string) preg_replace('/[*~`]/u', '', $trimmed));

            if (($url === null || $url === '') && array_intersect(['button', 'link-arrow'], self::classes($node)) !== []) {
                return '';   // an action with no public page ("Teklif İste" to the form below)
            }

            return $url !== null && $url !== '' && $trimmed !== '' ? "[{$trimmed}]({$url})" : $trimmed;
        }

        return $inner;
    }

    private function block(string $text): void
    {
        $text = trim($text, " \t\n");

        if ($text !== '') {
            $this->out[] = $text;
        }
    }

    /**
     * One list item; a list directly inside it becomes indented items.
     *
     * @return list<string>
     */
    private function item(MirrorNode $li, bool $ordered, int $index): array
    {
        $nested = array_values(array_filter(
            $li->children,
            fn (MirrorNode $child): bool => $child->isElement() && in_array($child->tag, ['ul', 'ol'], true) && ! self::skipped($child),
        ));
        $rest = array_values(array_filter($li->children, fn (MirrorNode $child): bool => ! in_array($child, $nested, true)));
        $text = self::strip((string) preg_replace(self::WS, ' ', $this->join($rest)));
        $lines = [];

        if ($text !== '') {
            $lines[] = $ordered ? "{$index}. {$text}" : "- {$text}";
        }

        foreach ($nested as $sub) {
            $writer = new self($this->link);
            $writer->walk($sub);

            foreach ($writer->out as $block) {
                foreach (explode("\n", $block) as $line) {
                    $lines[] = ($ordered ? '   ' : '  ').$line;
                }
            }
        }

        return $lines;
    }

    private function walk(MirrorNode $node): void
    {
        if (! $node->isElement() || self::skipped($node)) {
            return;
        }

        $tag = $node->tag;

        if ($tag === 'summary') {
            /* Accordion question (FAQ, product details): a small heading, one
               level below the heading it follows; nothing for an icon-only
               trigger (a help bubble). */
            $text = self::strip((string) preg_replace(self::WS, ' ', $this->inline($node)));

            if ($text !== '') {
                $this->block(str_repeat('#', min(6, $this->level + 1)).' '.$text);
            }
        } elseif (self::isHeading($node)) {
            $this->level = (int) $tag[1];
            $this->block(str_repeat('#', $this->level).' '.self::strip((string) preg_replace(self::WS, ' ', $this->inline($node))));
        } elseif ($tag === 'ul' || $tag === 'ol') {
            $items = [];
            $index = 0;

            foreach ($node->children as $child) {
                if ($child->isElement() && $child->tag === 'li' && ! self::skipped($child)) {
                    array_push($items, ...$this->item($child, $tag === 'ol', ++$index));
                }
            }

            $this->block(implode("\n", $items));
        } elseif ($tag === 'table') {
            $this->table($node);
        } elseif ($tag === 'dl') {
            $rows = [];
            $key = null;

            foreach (self::flatten($node, ['dt', 'dd']) as $child) {
                $text = self::strip((string) preg_replace(self::WS, ' ', $this->inline($child)));

                if ($child->tag === 'dt') {
                    $key = $text;
                } elseif ($text !== '') {
                    $rows[] = $key !== null && $key !== '' ? "- **{$key}:** {$text}" : "- {$text}";
                }
            }

            $this->block(implode("\n", $rows));
        } elseif ($tag === 'blockquote') {
            $this->block('> '.self::strip((string) preg_replace(self::WS, ' ', $this->inline($node))));
        } elseif (in_array($tag, self::INLINE, true)) {
            $this->block(self::flat($this->inline($node)));
        } elseif ($tag === 'p' || (in_array($tag, self::BLOCKS, true) && ! self::holdsBlocks($node))) {
            $this->block(self::flat($this->inline($node)));
        } else {
            /* A container: its blocks one by one; words and inline elements
               between them (a link after a heading) as one line each. */
            $run = [];
            $level = $this->level;

            foreach ([...$node->children, null] as $child) {
                if ($child !== null && ($child->kind === 'text' || ($child->isElement() && ! self::isBlock($child)))) {
                    $run[] = $child;

                    continue;
                }

                if ($run !== []) {
                    $this->block(self::flat($this->join($run)));
                    $run = [];
                }

                if ($child !== null) {
                    $this->walk($child);
                }
            }

            if (in_array('card', self::classes($node), true)) {
                $this->level = $level;   // a card's own heading ("Cayma Formu") does not hold what follows it
            }
        }
    }

    private function table(MirrorNode $node): void
    {
        $rows = [];
        $heads = [];

        foreach (self::flatten($node, ['tr']) as $tr) {
            $cells = array_values(array_filter($tr->children, fn (MirrorNode $cell): bool => $cell->isElement() && in_array($cell->tag, ['td', 'th'], true)));
            $texts = array_map(
                fn (MirrorNode $cell): string => str_replace('|', '\\|', self::strip((string) preg_replace(self::WS, ' ', $this->inline($cell)))),
                $cells,
            );

            if ($texts !== []) {
                $rows[] = $texts;
                $heads[] = array_map(fn (MirrorNode $cell): string => $cell->tag, $cells);
            }
        }

        if ($rows === []) {
            return;
        }

        /* A table of rows that each name one thing (<th> then <td>): key and value. */
        $hasHead = array_filter($node->children, fn (MirrorNode $child): bool => $child->isElement() && $child->tag === 'thead') !== [];

        if (! $hasHead && array_all($heads, fn (array $head): bool => $head === ['th', 'td'])) {
            $this->block(implode("\n", array_map(fn (array $row): string => "- **{$row[0]}:** {$row[1]}", $rows)));

            return;
        }

        $width = max(array_map('count', $rows));
        $rows = array_map(fn (array $row): array => array_pad($row, $width, ''), $rows);

        /* A column left empty in every row (its only content an action, as
           "PDF İndir" on the page itself) is dropped with its header. */
        $keep = array_values(array_filter(
            range(0, $width - 1),
            fn (int $column): bool => count($rows) < 2 || array_any(array_slice($rows, 1), fn (array $row): bool => $row[$column] !== ''),
        ));
        $rows = array_map(fn (array $row): array => array_map(fn (int $column): string => $row[$column], $keep), $rows);

        $lines = ['| '.implode(' | ', $rows[0]).' |', '|'.str_repeat('---|', count($keep))];

        foreach (array_slice($rows, 1) as $row) {
            $lines[] = '| '.implode(' | ', $row).' |';
        }

        $this->block(implode("\n", $lines));
    }

    /**
     * Descendants with one of the tags (not looking inside them), skipped parts left out.
     *
     * @param  list<string>  $tags
     * @return list<MirrorNode>
     */
    private static function flatten(MirrorNode $node, array $tags): array
    {
        $found = [];

        foreach ($node->children as $child) {
            if (! $child->isElement() || self::skipped($child)) {
                continue;
            }

            if (in_array($child->tag, $tags, true)) {
                $found[] = $child;
            } else {
                array_push($found, ...self::flatten($child, $tags));
            }
        }

        return $found;
    }

    /**
     * Sections loaded on scroll keep their content in <noscript> inside
     * [data-lazy] (the no-JavaScript copy): the mirror reads that copy. A
     * form that lists products (the product page's "Birlikte Alın") is read
     * as content: its rows are labels.
     */
    private static function unlazy(MirrorNode $node, bool $opened = false): void
    {
        if (! $node->isElement()) {
            return;
        }

        if ($node->tag === 'form' && array_intersect(self::classes($node), self::OPEN_FORMS) !== []) {
            $node->tag = 'div';
            $opened = true;
        } elseif ($opened && $node->tag === 'label') {
            $node->tag = 'span';
        }

        if ($node->has('data-lazy')) {
            $children = [];

            foreach ($node->children as $child) {
                if ($child->isElement() && $child->tag === 'noscript') {
                    array_push($children, ...$child->children);
                } else {
                    $children[] = $child;
                }
            }

            $node->children = $children;
        }

        foreach ($node->children as $child) {
            self::unlazy($child, $opened);
        }
    }

    private static function skipped(MirrorNode $node): bool
    {
        if (in_array($node->tag, self::SKIP_TAGS, true) || $node->has('hidden') || $node->attr('aria-hidden') === 'true') {
            return true;
        }

        $classes = self::classes($node);

        if ($node->attr('role') === 'status' && in_array('alert--success', $classes, true)) {
            return true;    // the message a form shows after sending ("E-postanızı Kontrol Edin")
        }

        if ($node->tag === 'aside' && self::holds($node, 'data-steps-summary')) {
            return true;    // a step form's live answers ("Koku Profiliniz: Henüz seçilmedi")
        }

        foreach ($classes as $class) {
            if (in_array($class, self::SKIP_CLASSES, true)) {
                return true;
            }

            foreach (self::SKIP_ELEMENTS_OF as $block) {
                if (str_starts_with($class, $block.'__')) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function holds(MirrorNode $node, string $attribute): bool
    {
        foreach ($node->children as $child) {
            if ($child->isElement() && ($child->has($attribute) || self::holds($child, $attribute))) {
                return true;
            }
        }

        return false;
    }

    /** A paragraph's children include a block, a list, a table or a heading. */
    private static function holdsBlocks(MirrorNode $node): bool
    {
        foreach ($node->children as $child) {
            if ($child->isElement() && (in_array($child->tag, self::BLOCKS, true) || in_array($child->tag, ['ul', 'ol', 'table', 'dl'], true) || self::isHeading($child))) {
                return true;
            }
        }

        return false;
    }

    private static function isHeading(MirrorNode $node): bool
    {
        return $node->isElement() && preg_match('/^h[1-6]$/', $node->tag) === 1;
    }

    /** An element that starts a block of its own (not a word inside a line). */
    private static function isBlock(MirrorNode $node): bool
    {
        return $node->isElement() && ! in_array($node->tag, self::INLINE, true);
    }

    /**
     * A part of a component (a BEM element: "value-list__title") or a block:
     * pieces the page sets apart with layout, not with a space.
     */
    private static function isUnit(MirrorNode $node): bool
    {
        return $node->isElement() && (self::isBlock($node) || str_contains($node->attr('class') ?? '', '__'));
    }

    /** @return list<string> */
    private static function classes(MirrorNode $node): array
    {
        return preg_split('/['.self::SPACE.']+/u', $node->attr('class') ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * One paragraph: runs of whitespace become one space; a <br> stays a
     * Markdown line break (two spaces and a newline).
     */
    private static function flat(string $text): string
    {
        return implode("  \n", array_map(
            fn (string $part): string => self::strip((string) preg_replace(self::WS, ' ', $part)),
            explode("  \n", $text),
        ));
    }

    private static function strip(string $text): string
    {
        return (string) preg_replace('/^['.self::SPACE.']+|['.self::SPACE.']+$/u', '', $text);
    }

    private static function lstrip(string $text): string
    {
        return (string) preg_replace('/^['.self::SPACE.']+/u', '', $text);
    }

    private static function rstrip(string $text): string
    {
        return (string) preg_replace('/['.self::SPACE.']+$/u', '', $text);
    }

    private static function isSpace(string $character): bool
    {
        return $character !== '' && preg_match('/^['.self::SPACE.']+$/u', $character) === 1;
    }

    /** @param  list<string>  $endings */
    private static function endsWithAny(string $text, array $endings): bool
    {
        return array_any($endings, fn (string $ending): bool => str_ends_with($text, $ending));
    }

    /** @param  list<string>  $starts */
    private static function startsWithAny(string $text, array $starts): bool
    {
        return array_any($starts, fn (string $start): bool => str_starts_with($text, $start));
    }
}
