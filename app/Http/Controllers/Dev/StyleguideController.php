<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The styleguide of the design system inside the app (docs/10-design-system):
 * the files of the sibling design-system/ folder are read as they are, only
 * their root addresses (/css/, /js/, /templates/ …) move under /design/.
 * noindex everywhere, closed in production.
 *
 *   GET /design/                    the styleguide's first page
 *   GET /design/color.html          a styleguide page (_styleguide/)
 *   GET /design/templates/home.html a file of the folders in FOLDERS
 */
class StyleguideController extends Controller
{
    /** Folders open under /design/; the rest (src, tools, tests) is never served. */
    private const FOLDERS = ['assets', 'css', 'dist', 'emails', 'js', 'templates'];

    /** Files of the root the pages ask for. */
    private const FILES = ['favicon.ico', 'manifest.webmanifest', 'manifest.en.webmanifest'];

    private const TYPES = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'json' => 'application/json',
        'webmanifest' => 'application/manifest+json',
        'txt' => 'text/plain; charset=utf-8',
        'md' => 'text/markdown; charset=utf-8',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'webm' => 'video/webm',
        'mp4' => 'video/mp4',
        'vtt' => 'text/vtt; charset=utf-8',
    ];

    private const REWRITTEN = ['html', 'css', 'js', 'json', 'webmanifest'];

    public function __invoke(Request $request, string $path = 'index.html'): Response
    {
        abort_if(app()->isProduction(), 404);

        $file = $this->file($path);
        $extension = strtolower(pathinfo((string) $file, PATHINFO_EXTENSION));
        abort_if($file === null || ! isset(self::TYPES[$extension]), 404);

        $body = (string) file_get_contents($file);

        if (in_array($extension, self::REWRITTEN, true)) {
            $body = $this->rewrite($body);
        }

        $response = response($body, 200, [
            'Content-Type' => self::TYPES[$extension],
            'Cache-Control' => 'private, no-cache',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setEtag(md5($body));
        $response->isNotModified($request);

        return $response;
    }

    private function file(string $path): ?string
    {
        $root = realpath((string) config('shop.design_system'));

        if ($root === false) {
            return null;
        }

        $isShared = in_array($path, self::FILES, true)
            || (str_contains($path, '/') && in_array(Str::before($path, '/'), self::FOLDERS, true));
        $base = $isShared ? $root : $root.'/_styleguide';
        $file = realpath($base.'/'.$path);

        if ($file === false || ! is_file($file)) {
            return null;
        }

        $allowed = $isShared && str_contains($path, '/') ? $root.'/'.Str::before($path, '/') : $base;

        return str_starts_with($file, $allowed.'/') ? $file : null;
    }

    /** Root addresses at the start of a string or in a srcset move under /design/. */
    private function rewrite(string $body): string
    {
        $body = (string) preg_replace('#(?<=["\'`(,\s])/_styleguide/#', '/design/', $body);
        $names = implode('|', self::FOLDERS);
        $files = implode('|', array_map(fn (string $name): string => preg_quote($name, '#'), self::FILES));

        return (string) preg_replace('#(?<=["\'`(,\s])/(?=(?:'.$names.')/|(?:'.$files.')\b)#', '/design/', $body);
    }
}
