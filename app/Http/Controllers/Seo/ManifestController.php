<?php

namespace App\Http\Controllers\Seo;

use App\Support\Localization\Locales;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * /manifest.<kod>.webmanifest for a language whose static file pwa:build
 * has not written yet: the English manifest with its address and language
 * code swapped (the same rule as App\Console\Commands\BuildPwa).
 */
class ManifestController
{
    public function show(string $locale): Response
    {
        abort_unless(Locales::isActive($locale) && $locale !== Locales::DEFAULT, 404);

        $manifest = str_replace(['/en/', '"lang": "en"'], ["/{$locale}/", '"lang": "'.$locale.'"'], File::get(resource_path('pwa/manifest.en.webmanifest')));

        return response($manifest, 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }
}
