<?php

namespace App\Domain\Assistant;

use Illuminate\Support\HtmlString;

/**
 * One answer of the assistant: the text (HTML written here from escaped
 * parts and links of the shop), the products shown under it as cards, the
 * source line, and whether the question needs a person (hand-over).
 */
final readonly class Reply
{
    /**
     * @param  list<int>  $products  product ids, in order
     * @param  string|null  $topic  the contact topic of a hand-over (ContactTopics)
     */
    public function __construct(
        public HtmlString $html,
        public array $products = [],
        public ?string $note = null,
        public bool $handover = false,
        public ?string $topic = null,
    ) {}

    /** A plain sentence, escaped, as one paragraph. */
    public static function text(string $text, array $products = [], ?string $note = null): self
    {
        return new self(new HtmlString('<p>'.e($text).'</p>'), $products, $note);
    }

    /** A sentence with links (tagged()), as one paragraph. */
    public static function tagged(HtmlString $text, array $products = [], ?string $note = null): self
    {
        return new self(new HtmlString('<p>'.$text->toHtml().'</p>'), $products, $note);
    }

    /**
     * The message stored in the conversation.
     *
     * @return array{who: string, at: string, html: string, products: list<int>, note: ?string}
     */
    public function toMessage(): array
    {
        return [
            'who' => 'ai',
            'at' => now()->toIso8601String(),
            'html' => $this->html->toHtml(),
            'products' => $this->products,
            'note' => $this->note,
        ];
    }
}
