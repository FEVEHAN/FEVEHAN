<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every storefront address ends with a slash and is lowercase (decision
 * 0058, rules 5 and 7): a GET without the slash, or with capitals (an order
 * number typed as ORD-2026-000318), answers 301 to the canonical form.
 * Files (index.md, sitemap.xml) and the /.well-known/ addresses keep their name.
 */
class EnsureTrailingSlash
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $path = $request->getPathInfo();
        $isFile = str_contains(Str::afterLast($path, '/'), '.') || str_starts_with($path, '/.well-known/');
        $wanted = $path;

        if (! $isFile && ! str_ends_with($wanted, '/')) {
            $wanted .= '/';
        }

        if (preg_match('/[A-Z]/', $wanted) && ! $isFile) {
            $wanted = mb_strtolower($wanted);
        }

        if ($wanted !== $path) {
            $query = $request->getQueryString();

            return redirect()->to($request->getSchemeAndHttpHost().$request->getBaseUrl().$wanted.($query ? '?'.$query : ''), 301);
        }

        return $next($request);
    }
}
