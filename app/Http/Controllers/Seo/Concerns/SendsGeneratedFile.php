<?php

namespace App\Http\Controllers\Seo\Concerns;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A generated file (robots.txt, sitemaps, llms.txt, feeds, Markdown
 * mirrors) as the public pages are sent (PageCache): "public, max-age=0"
 * with an ETag, so a crawler that has it gets 304.
 */
trait SendsGeneratedFile
{
    /**
     * @param  array<string, string>  $headers
     */
    protected function generatedFile(Request $request, string $content, string $type, array $headers = []): Response
    {
        $response = new Response($content, 200, ['Content-Type' => $type, ...$headers]);
        $response->headers->set('Cache-Control', 'public, max-age=0');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setEtag(hash('xxh128', $content));
        $response->isNotModified($request);

        return $response;
    }
}
