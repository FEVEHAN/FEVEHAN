<?php

namespace App\Filament\Support\RichContent;

use Tiptap\Core\Mark;
use Tiptap\Utils\HTML;

/** A span that carries a class (badge, nowrap). */
final class DesignSystemSpan extends Mark
{
    public static $name = 'dsSpan';

    /** @return array<int, array<string, mixed>> */
    public function parseHTML(): array
    {
        return [[
            'tag' => 'span',
            'priority' => 40,
            'getAttrs' => fn ($DOMNode): bool => $DOMNode->hasAttribute('class'),
        ]];
    }

    /** @param  array<string, mixed>  $HTMLAttributes */
    public function renderHTML($mark, $HTMLAttributes = []): array
    {
        return ['span', HTML::mergeAttributes([], $HTMLAttributes), 0];
    }
}
