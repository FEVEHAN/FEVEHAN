<?php

namespace App\Filament\Support\RichContent;

use App\Filament\Support\DesignSystemRichContent;
use Tiptap\Core\Extension;

/** The shared attributes, on every type the design system marks up. */
final class DesignSystemAttributes extends Extension
{
    public static $name = 'dsAttributes';

    /** @return array<int, array<string, mixed>> */
    public function addGlobalAttributes(): array
    {
        $attributes = [];

        foreach (DesignSystemRichContent::ATTRIBUTES as $name) {
            $attributes[$name] = [
                'default' => null,
                'parseHTML' => fn ($DOMNode) => $DOMNode->hasAttribute($name) ? $DOMNode->getAttribute($name) : null,
                'renderHTML' => fn ($attrs) => filled($attrs->{$name} ?? null) ? [$name => $attrs->{$name}] : null,
            ];
        }

        return [['types' => DesignSystemRichContent::TYPES, 'attributes' => $attributes]];
    }
}
