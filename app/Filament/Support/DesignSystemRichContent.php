<?php

namespace App\Filament\Support;

use App\Filament\Support\RichContent\DesignSystemAttributes;
use App\Filament\Support\RichContent\DesignSystemBlock;
use App\Filament\Support\RichContent\DesignSystemSpan;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Facades\FilamentAsset;
use Tiptap\Core\Extension;

/**
 * Keeps the design system's markup through the rich editor: classes,
 * anchors, table roles and data-label, wrapper divs (table-wrap, alert) and
 * classed spans (badge). Without it TipTap would drop them on the first
 * save. The browser half is resources/js/filament/rich-content-plugins/
 * design-system.js; the saved HTML still goes through HtmlSanitizer.
 */
final class DesignSystemRichContent implements RichContentPlugin
{
    /** Attributes kept on the nodes and marks below. */
    public const ATTRIBUTES = [
        'class', 'id', 'role', 'scope', 'translate', 'lang', 'title',
        'data-label', 'aria-label', 'aria-describedby', 'aria-hidden',
    ];

    /** What carries them. */
    public const TYPES = [
        'paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList', 'listItem',
        'table', 'tableRow', 'tableCell', 'tableHeader', 'horizontalRule', 'codeBlock',
        'dsBlock', 'dsSpan', 'code', 'bold', 'italic', 'underline', 'strike',
    ];

    public static function make(): self
    {
        return new self;
    }

    /** @return array<Extension> */
    public function getTipTapPhpExtensions(): array
    {
        return [new DesignSystemAttributes, new DesignSystemBlock, new DesignSystemSpan];
    }

    /** @return array<string> */
    public function getTipTapJsExtensions(): array
    {
        return [FilamentAsset::getScriptSrc('rich-content-plugins/design-system')];
    }

    /** @return array<RichEditorTool> */
    public function getEditorTools(): array
    {
        return [];
    }

    /** @return array<Action> */
    public function getEditorActions(): array
    {
        return [];
    }
}
