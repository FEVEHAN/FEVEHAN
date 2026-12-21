<?php

namespace App\Domain\Seo;

/**
 * The links of a Markdown mirror (MarkdownMirror's resolver): which link
 * on a rendered page stays a link, and to which public address. The rules
 * of the design system's mirror (tools/build.py › mirrors(), mirror.py ›
 * Links) on real addresses:
 *
 * - A page of this site (an address of the rendering host, the site's own
 *   address or a path) is written with the canonical host
 *   (config('shop.url')) and without its fragment. Only pages count: their
 *   path ends with a slash; a file (/assets/…pdf) and an address with a
 *   query (a filtered list, not a page of its own) keep their text only.
 * - The page itself (its print copy, "Daha Fazla Değerlendirme" on its own
 *   product page) keeps the text without a link.
 * - https:, mailto: and tel: links to elsewhere stay as they are; any
 *   other link (#section, javascript:, http:) keeps its text only.
 */
final class MirrorLinks
{
    /** @var list<string> */
    private array $roots;

    /**
     * @param  string  $canonical  the page's canonical address
     * @param  list<string>  $roots  scheme and host of this site as the page wrote it ("http://127.0.0.1:8000")
     */
    public function __construct(private readonly string $canonical, array $roots = [])
    {
        $this->roots = array_values(array_unique(array_filter(array_map(
            fn (string $root): string => rtrim($root, '/'),
            [...$roots, (string) config('app.url'), (string) config('shop.url')],
        ))));
    }

    public function __invoke(string $href, string $text): ?string
    {
        $href = trim($href);

        if (str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
            return $href;
        }

        $path = $this->localPath($href);

        if ($path === null) {
            return str_starts_with($href, 'https://') && $href !== $this->canonical ? $href : null;
        }

        $path = explode('#', $path, 2)[0];

        if (str_contains($path, '?') || ! str_ends_with($path, '/')) {
            return null;
        }

        $url = shop_url($path);

        return $url === $this->canonical ? null : $url;
    }

    /** "/mum/?page=2#x" for a link to this site, null for elsewhere. */
    private function localPath(string $href): ?string
    {
        if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
            return $href;
        }

        foreach ($this->roots as $root) {
            if ($href === $root) {
                return '/';
            }

            if (str_starts_with($href, $root.'/') || str_starts_with($href, $root.'?') || str_starts_with($href, $root.'#')) {
                $rest = substr($href, strlen($root));

                return str_starts_with($rest, '/') ? $rest : '/'.$rest;
            }
        }

        return null;
    }
}
