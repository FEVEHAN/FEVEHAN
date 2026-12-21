<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The framework writes three things the design system's HTML rules (its
 * html-validate setup, docs/10-design-system/90-code-standards.md) refuse:
 * `autocomplete="off"` on the hidden CSRF field, self-closing void tags
 * (`<link ... />` from Vite), a no-break space typed inside a phone number
 * (the entity is expected) and trailing blanks at line ends. Pages go out
 * without them. Page cache sits outside this middleware, so the cached copy
 * is already tidy.
 */
class TidyHtml
{
    private const VOID = 'area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || $response->isRedirection()) {
            return $response;
        }

        $html = $response->getContent();

        if (! is_string($html) || $html === '') {
            return $response;
        }

        $response->setContent(self::tidy($html));

        return $response;
    }

    public static function tidy(string $html): string
    {
        $html = (string) preg_replace('/(<input\b[^>]*\btype="hidden"[^>]*?)\s+autocomplete="off"/i', '$1', $html);
        $html = (string) preg_replace('/(<(?:'.self::VOID.')\b[^>]*?)\s*\/>/i', '$1>', $html);

        /* Digit groups (phone numbers) joined by a no-break space are written as the entity; scripts are left alone. */
        $html = (string) preg_replace_callback(
            '/(<script\b.*?<\/script>)|(?<=\d)\x{00A0}(?=\d)/su',
            fn (array $match): string => ($match[1] ?? '') !== '' ? $match[1] : '&nbsp;',
            $html,
        );

        /* Text that keeps its blanks (preformatted blocks, text areas) is left as it is. */
        if (! preg_match('/<(?:pre|textarea)\b/i', $html)) {
            $html = (string) preg_replace('/[ \t]+(\r?\n)/', '$1', $html);
        }

        return $html;
    }
}
