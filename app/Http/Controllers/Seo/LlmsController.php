<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\Llms;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * llms.txt and llms-full.txt (App\Domain\Seo\Llms).
 */
class LlmsController
{
    use SendsGeneratedFile;

    public function index(Request $request, Llms $llms): Response
    {
        return $this->generatedFile($request, $llms->index(), 'text/plain; charset=utf-8');
    }

    public function full(Request $request, Llms $llms): Response
    {
        return $this->generatedFile($request, $llms->full(), 'text/plain; charset=utf-8');
    }
}
