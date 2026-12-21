<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * The CSP report endpoint and the log summary (docs/20-architecture/50-security.md).
 */
class CspReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_policy_names_the_report_address(): void
    {
        $response = $this->get(route('home'));

        $header = $response->headers->get('Content-Security-Policy-Report-Only');

        $this->assertStringContainsString('report-uri /csp-report', (string) $header);
        $this->assertStringContainsString('report-to csp', (string) $header);
        $this->assertSame('csp="/csp-report"', $response->headers->get('Reporting-Endpoints'));
    }

    public function test_an_old_style_report_is_logged_without_the_query(): void
    {
        Log::shouldReceive('channel')->with('csp')->once()->andReturnSelf();
        Log::shouldReceive('warning')->once()->withArgs(function (string $message, array $row): bool {
            return $message === 'csp'
                && $row['directive'] === 'script-src-elem'
                && $row['blocked'] === 'https://evil.example/x.js'
                && $row['page'] === 'http://localhost/sepet/'
                && $row['line'] === 12;
        });

        $this->postJson(route('csp.report'), ['csp-report' => [
            'effective-directive' => 'script-src-elem',
            'blocked-uri' => 'https://evil.example/x.js',
            'document-uri' => 'http://localhost/sepet/?t=secret',
            'line-number' => 12,
        ]], ['Content-Type' => 'application/csp-report'])->assertNoContent();
    }

    public function test_the_reporting_api_shape_is_read_and_extensions_are_ignored(): void
    {
        Log::shouldReceive('channel')->with('csp')->once()->andReturnSelf();
        Log::shouldReceive('warning')->once();

        $this->postJson(route('csp.report'), [
            ['type' => 'csp-violation', 'body' => ['effectiveDirective' => 'img-src', 'blockedURL' => 'https://cdn.example/a.png', 'documentURL' => 'http://localhost/']],
            ['type' => 'csp-violation', 'body' => ['effectiveDirective' => 'script-src', 'blockedURL' => 'chrome-extension://abc/inject.js', 'documentURL' => 'http://localhost/']],
        ], ['Content-Type' => 'application/reports+json'])->assertNoContent();
    }

    public function test_a_broken_body_is_accepted_and_ignored(): void
    {
        Log::shouldReceive('channel')->never();

        $this->call('POST', route('csp.report'), content: 'not json')->assertNoContent();
    }

    public function test_the_summary_lists_the_violations_and_the_empty_log_clears_the_policy(): void
    {
        $storage = sys_get_temp_dir().'/csp-'.uniqid();
        File::ensureDirectoryExists($storage.'/logs');
        $this->app->useStoragePath($storage);

        $this->artisan('csp:violations')->expectsOutputToContain('can be enforced')->assertSuccessful();

        File::put($storage.'/logs/csp-'.now()->toDateString().'.log', '['.now()->toDateTimeString().'] testing.WARNING: csp {"directive":"img-src","blocked":"https://cdn.example/a.png","page":"http://localhost/"}'."\n");

        $this->artisan('csp:violations')->expectsOutputToContain('img-src › https://cdn.example/a.png')->assertFailed();

        File::deleteDirectory($storage);
    }
}
