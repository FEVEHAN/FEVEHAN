<?php

namespace App\Domain\Content\Blog;

use App\Domain\Content\HeadingAnchors;
use App\Domain\Content\HtmlSanitizer;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Illuminate\Support\HtmlString;

/**
 * An article's text for the page (pages_content.py › article): cleaned,
 * cut in two where the video and the inline product stand (after the
 * first media_after top-level blocks), and its h2 headings with their ids
 * for the table of contents. A text that was not saved from the panel (an
 * import, a seed) gets its anchors here, so the contents never go missing.
 */
final class ArticleBody
{
    /** @var list<string> */
    private array $blocks = [];

    /** @var list<array{0: string, 1: string}> */
    private array $headings = [];

    public function __construct(?string $html, private readonly ?int $mediaAfter = null)
    {
        $clean = HeadingAnchors::add(app(HtmlSanitizer::class)->clean($html));

        if (trim($clean) === '') {
            return;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$clean.'</body></html>', LIBXML_NOERROR);

        /** @var Node $node */
        foreach ($document->body->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE && trim((string) $node->textContent) === '') {
                continue;
            }

            if ($node instanceof Element && $node->localName === 'h2' && $node->getAttribute('id')) {
                $this->headings[] = [trim((string) $node->textContent), (string) $node->getAttribute('id')];
            }

            $this->blocks[] = $document->saveHtml($node);
        }
    }

    /** The text before the media (all of it when there is no cut). */
    public function before(): HtmlString
    {
        return new HtmlString(implode('', array_slice($this->blocks, 0, $this->cut())));
    }

    /** The text after the media, or null when the media closes the text. */
    public function after(): ?HtmlString
    {
        $rest = array_slice($this->blocks, $this->cut());

        return $rest === [] ? null : new HtmlString(implode('', $rest));
    }

    /**
     * The h2 headings: [title, id], for <x-toc>.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    public function isEmpty(): bool
    {
        return $this->blocks === [];
    }

    private function cut(): int
    {
        $count = count($this->blocks);

        return $this->mediaAfter === null ? $count : max(0, min($this->mediaAfter, $count));
    }
}
