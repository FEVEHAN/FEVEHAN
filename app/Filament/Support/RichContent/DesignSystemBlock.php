<?php

namespace App\Filament\Support\RichContent;

use Tiptap\Core\Node;
use Tiptap\Utils\HTML;

/** A wrapper div (table-wrap, alert, card) that is none of the editor's own blocks. */
final class DesignSystemBlock extends Node
{
    public static $name = 'dsBlock';

    public static $priority = 40;

    /** @return array<int, array<string, mixed>> */
    public function parseHTML(): array
    {
        return [[
            'tag' => 'div',
            'priority' => 40,
            'getAttrs' => fn ($DOMNode): bool => ! in_array('lead', explode(' ', (string) $DOMNode->getAttribute('class')), true)
                && ! $DOMNode->hasAttribute('data-type')
                && ! $DOMNode->hasAttribute('data-config')
                && ! $DOMNode->hasAttribute('data-id'),
        ]];
    }

    /** @param  array<string, mixed>  $HTMLAttributes */
    public function renderHTML($node, $HTMLAttributes = []): array
    {
        return ['div', HTML::mergeAttributes([], $HTMLAttributes), 0];
    }
}
