<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The browser's report of a Content-Security-Policy violation
 * (docs/20-architecture/50-security.md): both shapes arrive here, the old
 * report-uri one (application/csp-report) and the Reporting API's
 * (application/reports+json). Nothing is stored but a short line in the
 * csp log; `php artisan csp:violations` reads it back to say when the policy
 * can be enforced. No cookies, no session, the address of the page without
 * its query.
 */
class CspReportController extends Controller
{
    private const MAX_BYTES = 16384;

    private const BROWSER_SCHEMES = ['chrome-extension', 'moz-extension', 'safari-extension', 'safari-web-extension', 'webkit-masked-url'];

    public function __invoke(Request $request): Response
    {
        $body = Str::limit((string) $request->getContent(), self::MAX_BYTES, '');
        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            return response()->noContent();
        }

        $reports = array_is_list($payload) ? $payload : [$payload];

        foreach (array_slice($reports, 0, 10) as $report) {
            $row = $this->normalize(is_array($report) ? $report : []);

            if ($row !== null) {
                Log::channel('csp')->warning('csp', $row);
            }
        }

        return response()->noContent();
    }

    /**
     * @param  array<mixed>  $report
     * @return array<string, int|string|null>|null
     */
    private function normalize(array $report): ?array
    {
        $body = $report['csp-report'] ?? $report['body'] ?? null;

        if (! is_array($body)) {
            return null;
        }

        $blocked = (string) ($body['blocked-uri'] ?? $body['blockedURL'] ?? $body['blockedURI'] ?? '');

        if (in_array(Str::before($blocked, ':'), self::BROWSER_SCHEMES, true)) {
            return null;
        }

        return [
            'directive' => $this->text($body['effective-directive'] ?? $body['effectiveDirective'] ?? $body['violated-directive'] ?? null, 40),
            'blocked' => $this->text($blocked === '' ? 'inline' : $blocked, 200),
            'page' => $this->text(Str::before((string) ($body['document-uri'] ?? $body['documentURL'] ?? $body['documentURI'] ?? ''), '?'), 200),
            'source' => $this->text($body['source-file'] ?? $body['sourceFile'] ?? null, 200),
            'line' => isset($body['line-number']) || isset($body['lineNumber']) ? (int) ($body['line-number'] ?? $body['lineNumber']) : null,
            'sample' => $this->text($body['script-sample'] ?? $body['sample'] ?? null, 80),
        ];
    }

    private function text(mixed $value, int $limit): ?string
    {
        return is_string($value) && $value !== '' ? Str::limit($value, $limit, '') : null;
    }
}
