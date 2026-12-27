<?php

namespace App\Http\Middleware;

use App\Domain\Assistant\LiveSupport;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Storefront security headers (docs/20-architecture/50-security.md): a CSP
 * with a per-request nonce shared with Vite and Livewire, no inline script
 * or style attribute, frames and form posts only to the payment providers.
 * Sent as Report-Only until SECURITY_CSP_ENFORCE=true (the docs: report
 * first, enforce when no violation comes in).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        /* The storefront's policy has no unsafe-eval: Livewire serves its CSP-safe script here (the panel keeps the full one). */
        config(['livewire.csp_safe' => true]);

        $response = $next($request);

        $socket = LiveSupport::socket();
        $reverb = $socket === null ? '' : sprintf(' %s://%s:%d', $socket['tls'] ? 'wss' : 'ws', $socket['host'], $socket['port']);
        $providers = 'https://*.iyzipay.com https://*.paytr.com';
        $policy = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'inline-speculation-rules'".(config('shop.ga4') ? ' https://www.googletagmanager.com' : ''),
            "style-src 'self' 'nonce-{$nonce}'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'".(config('shop.ga4') ? ' https://*.google-analytics.com' : '').$reverb,
            "frame-src {$providers}",
            "form-action 'self' {$providers}",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            'report-uri '.route('csp.report', absolute: false),
            'report-to csp',
        ]).($request->isSecure() ? '; upgrade-insecure-requests' : '');

        $header = config('app.csp_enforce') ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
        $response->headers->set($header, $policy);
        $response->headers->set('Reporting-Endpoints', 'csp="'.route('csp.report', absolute: false).'"');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(self)');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains; preload');
        }

        return $response;
    }
}
