<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\WebApp;
use App\Support\Localization\Locales;
use Symfony\Component\HttpFoundation\Response;

/**
 * /manifest.webmanifest and /manifest.<kod>.webmanifest: the web app
 * manifest of a language that is on (App\Domain\Seo\WebApp); a language
 * that is off has none.
 */
class ManifestController
{
    public function show(WebApp $app, string $locale = Locales::DEFAULT): Response
    {
        $manifest = $app->manifest($locale);

        abort_if($manifest === null, 404);

        return response($manifest, 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }
}
