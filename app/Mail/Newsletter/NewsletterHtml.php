<?php

namespace App\Mail\Newsletter;

use App\Domain\Content\HtmlSanitizer;
use App\Mail\Support\MailStyle;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * The panel's rich text as e-mail HTML: e-mail clients read no stylesheet,
 * so every element carries its style, in the values of the other e-mails
 * (MailStyle); links become absolute addresses.
 */
final class NewsletterHtml
{
    private const KEPT = ['href', 'start', 'style'];

    public static function render(string $html): string
    {
        $document = HTMLDocument::createEmpty();
        $body = $document->createElement('body');
        $document->appendChild($body);
        $body->innerHTML = app(HtmlSanitizer::class)->clean($html);

        foreach (iterator_to_array($body->querySelectorAll('*')) as $element) {
            /** @var Element $element */
            $name = strtolower($element->localName);
            $inList = $element->closest('li') !== null;

            if ($name === 'a') {
                $href = self::address((string) $element->getAttribute('href'));

                if ($href === null) {
                    $element->replaceWith(...iterator_to_array($element->childNodes));

                    continue;
                }

                $element->setAttribute('href', $href);
            }

            foreach (iterator_to_array($element->attributes, false) as $attribute) {
                if (! in_array(strtolower($attribute->name), self::KEPT, true)) {
                    $element->removeAttribute($attribute->name);
                }
            }

            $style = self::style($name, $inList);

            if ($style !== null) {
                $element->setAttribute('style', $style);
            }
        }

        return $body->innerHTML;
    }

    /** An address that works in an inbox: /mum/ → https://…/mum/; null for none. */
    public static function address(string $href): ?string
    {
        $href = trim($href);

        return match (true) {
            $href === '', str_starts_with($href, '#') => null,
            preg_match('/^(https?:\/\/|mailto:|tel:)/i', $href) === 1 => $href,
            str_starts_with($href, '//') => 'https:'.$href,
            default => rtrim(url('/'), '/').'/'.ltrim($href, '/'),
        };
    }

    private static function style(string $name, bool $inList): ?string
    {
        $text = 'font-size:16px;line-height:24px;color:'.MailStyle::TEXT.';';

        return match ($name) {
            'p' => ($inList ? 'margin:0;' : 'margin:0 0 16px;').$text,
            'h2' => 'margin:24px 0 12px;font-size:18px;line-height:26px;font-weight:600;color:'.MailStyle::TEXT.';',
            'h3' => 'margin:24px 0 12px;font-size:16px;line-height:24px;font-weight:600;color:'.MailStyle::TEXT.';',
            'ul', 'ol' => ($inList ? 'margin:8px 0 0;' : 'margin:0 0 16px;').'padding:0 0 0 24px;'.$text,
            'li' => 'margin:0 0 8px;',
            'blockquote' => 'margin:0 0 16px;padding:0 0 0 16px;border-left:3px solid '.MailStyle::BORDER.';',
            'hr' => 'margin:24px 0;border:0;border-top:1px solid '.MailStyle::BORDER.';',
            'a' => 'color:'.MailStyle::LINK.';text-decoration:underline;',
            default => null,
        };
    }
}
