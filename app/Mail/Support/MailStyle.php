<?php

namespace App\Mail\Support;

/**
 * The e-mail palette and type (design-system/src/emails.py): e-mail clients
 * read no stylesheet, so the components write these values inline. They are
 * the resolved values of the design tokens (css/tokens: primitives, themes,
 * semantic), light theme only; a token change in the design system is
 * copied here.
 */
final class MailStyle
{
    /** --color-action: the primary button. */
    public const INK = '#131211';

    /** --color-on-action. */
    public const ON_INK = '#FFFFFF';

    /** --color-surface: the 600px card. */
    public const PAPER = '#FFFFFF';

    /** --color-text. */
    public const TEXT = '#1D1B19';

    /** --color-text-secondary: small print, footer, meta lines. */
    public const MUTED = '#5C5852';

    /** --color-link: links in running text (always underlined). */
    public const LINK = '#45715E';

    /** --color-border. */
    public const BORDER = '#E1DED9';

    /** --color-bg-subtle: the page around the card, boxes, thumbnails. */
    public const SUBTLE = '#F5F4F2';

    /** --color-accent-strong: the gift card. */
    public const ACCENT = '#142D22';

    /** --color-on-accent. */
    public const ON_ACCENT = '#FFFFFF';

    /** --color-warning-subtle: a box that asks for action. */
    public const WARNING_BG = '#FDF5E1';

    /** System font stack (no web fonts in e-mail). */
    public const FONT = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";

    /** Codes to type or read out: return code, coupon, gift card, login code. */
    public const MONO = 'SFMono-Regular, Menlo, Consolas, monospace';
}
