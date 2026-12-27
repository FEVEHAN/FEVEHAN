<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\ProductFeed;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The product feed (App\Domain\Seo\ProductFeed): Google Merchant RSS 2.0
 * (.xml), a text file (.csv) or JSON (.json), Turkish or English. Kept out of the search
 * results: it is data for Merchant Center and assistants, not a page.
 */
class FeedController
{
    use SendsGeneratedFile;

    public function __invoke(Request $request, ProductFeed $feed, string $locale, string $format): Response
    {
        abort_unless(Locales::isActive($locale), 404);

        $headers = ['X-Robots-Tag' => 'noindex', 'Content-Language' => $locale];

        return match ($format) {
            'json' => $this->generatedFile($request, $feed->json($locale), 'application/json; charset=utf-8', $headers),
            'csv' => $this->generatedFile($request, $feed->csv($locale), 'text/csv; charset=utf-8', $headers),
            default => $this->generatedFile($request, $feed->xml($locale), 'application/xml; charset=utf-8', $headers),
        };
    }
}
