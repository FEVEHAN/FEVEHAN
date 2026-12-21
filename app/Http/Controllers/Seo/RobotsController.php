<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\Robots;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * robots.txt (App\Domain\Seo\Robots): crawlers welcome, personal pages out,
 * the sitemap index named.
 */
class RobotsController
{
    use SendsGeneratedFile;

    public function __invoke(Request $request, Robots $robots): Response
    {
        return $this->generatedFile($request, $robots->text(), 'text/plain; charset=utf-8');
    }
}
