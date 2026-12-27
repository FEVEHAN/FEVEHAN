<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\WebApp;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /sw.js (App\Domain\Seo\WebApp): the service worker of the build and the
 * languages that are on, built when it is asked for; a browser that has it
 * gets 304.
 */
class ServiceWorkerController
{
    use SendsGeneratedFile;

    public function __invoke(Request $request, WebApp $app): Response
    {
        $worker = $app->worker();

        abort_if($worker === null, 404);

        return $this->generatedFile($request, $worker, 'text/javascript; charset=utf-8');
    }
}
