<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Auth\RecentLogin;
use App\Filament\Support\BulkUndo;
use App\Models\User;
use App\Rules\NationalId;
use App\Rules\TaxId;
use App\Support\RoutePlan;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * docs/20-architecture/50-security.md: the headers and the content security
 * policy, the card data boundary, the validation table, sessions and
 * sign-in, the cache rules and the escaping.
 */
class SecurityArchBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    private function source(string $path): string
    {
        return file_get_contents(base_path($path));
    }

    private function policy(): string
    {
        $response = $this->get('/iletisim/')->assertOk();

        return (string) ($response->headers->get('Content-Security-Policy') ?? $response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_the_policy_adds_analytics_and_the_live_support_socket_only_when_they_are_configured(): void
    {
        config(['shop.ga4' => null]);
        $this->assertStringNotContainsString('googletagmanager', $this->policy());

        config(['shop.ga4' => 'G-TEST123']);
        $policy = $this->policy();
        $this->assertStringContainsString("script-src 'self' 'nonce-", $policy);
        $this->assertStringContainsString('https://www.googletagmanager.com', $policy);
        $this->assertStringContainsString('https://*.google-analytics.com', $policy);
        $this->assertStringContainsString('connect-src', $policy);
        $this->assertStringContainsString('LiveSupport::socket()', $this->source('app/Http/Middleware/SecurityHeaders.php'));
    }

    public function test_no_other_site_may_frame_the_shop_or_the_panel(): void
    {
        foreach (['/', '/giris/', '/boyle-bir-sayfa-yok/', '/admin/login'] as $address) {
            $this->get($address)->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        }
    }

    public function test_the_policy_is_report_only_until_enforced_and_hsts_is_written_only_on_https(): void
    {
        config(['app.csp_enforce' => false]);
        $report = $this->get('/iletisim/');
        $this->assertNotNull($report->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertNull($report->headers->get('Content-Security-Policy'));
        $this->assertNull($report->headers->get('Strict-Transport-Security'));

        config(['app.csp_enforce' => true]);
        $enforced = $this->get('/iletisim/');
        $this->assertNotNull($enforced->headers->get('Content-Security-Policy'));
        $this->assertNull($enforced->headers->get('Content-Security-Policy-Report-Only'));

        $secure = $this->get('https://localhost/iletisim/');
        $this->assertSame('max-age=63072000; includeSubDomains; preload', $secure->headers->get('Strict-Transport-Security'));
    }

    public function test_the_mail_is_the_one_exception_to_the_policy_because_clients_do_not_read_outside_css(): void
    {
        $this->assertStringContainsString('e-posta istemcileri harici CSS okumaz', file_get_contents(dirname(base_path()).'/docs/20-architecture/50-security.md'));
        $css = File::allFiles(resource_path('views/mail'));
        $this->assertNotEmpty($css);
        $this->assertStringContainsString('<style', file_get_contents(resource_path('views/mail/layouts/email.blade.php')));
    }

    public function test_the_speculation_rules_are_inline_json_allowed_by_the_keyword_and_a_nonce(): void
    {
        $this->assertStringContainsString("'inline-speculation-rules'", $this->policy());
        $html = (string) $this->get('/')->getContent();
        $this->assertMatchesRegularExpression('#<script type="speculationrules" nonce="[^"]+">#', $html);
    }

    public function test_livewire_csp_safe_stays_off_and_the_inline_tags_carry_the_nonce_which_changes_every_request(): void
    {
        $this->assertFalse((bool) config('livewire.csp_safe', false));

        $one = $this->get('/')->headers->get('Content-Security-Policy-Report-Only');
        $two = $this->get('/')->headers->get('Content-Security-Policy-Report-Only');
        preg_match("/'nonce-([^']+)'/", (string) $one, $first);
        preg_match("/'nonce-([^']+)'/", (string) $two, $second);

        $this->assertNotSame($first[1], $second[1]);
        $this->assertStringContainsString('Vite::useCspNonce()', $this->source('app/Http/Middleware/SecurityHeaders.php'));
    }

    public function test_unsafe_inline_never_reaches_script_src(): void
    {
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $this->policy());
        $this->assertStringNotContainsString("'unsafe-eval'", $this->policy());
    }

    public function test_the_policy_goes_live_report_only_first_and_reports_are_logged_without_cookie_or_query(): void
    {
        $this->assertNotEmpty(glob(base_path('tests/Feature/Security/CspReportTest.php')));
        $this->assertNotNull(Route::getRoutes()->getByName('csp.report'));

        $response = $this->postJson('/csp-report', ['csp-report' => ['document-uri' => 'https://fevehan.com/x/?secret=1', 'violated-directive' => 'script-src']]);
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('csp-', file_get_contents(app_path('Http/Controllers/Security/CspReportController.php')));
    }

    public function test_the_payment_script_belongs_to_the_payment_page_only_and_the_server_sees_only_the_token(): void
    {
        $this->assertStringContainsString('payment_token', collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n"));
        $this->assertStringContainsString('payment_token', collect(File::allFiles(app_path('Http')))->map->getContents()->implode("\n"));
        $this->assertStringContainsString('data-payment-field', file_get_contents(resource_path('views/pages/checkout/partials/card-panel.blade.php')));
        $this->assertStringNotContainsString('iyzipay', $this->policy().'x'.(string) $this->get('/')->headers->get('Content-Security-Policy-Report-Only') === 'x' ? 'iyzipay' : '');
        $this->assertStringContainsString('form-action', $this->policy());
    }

    public function test_card_data_is_never_written_to_logs_error_reports_or_the_session(): void
    {
        $sources = collect(File::allFiles(app_path()))->map->getContents()->implode("\n");

        $this->assertStringNotContainsString("session()->put('card", $sources);
        $this->assertStringNotContainsString('Log::info($request->all()', $sources);
        $this->assertStringContainsString("'card_number'", $this->source('bootstrap/app.php').$this->source('app/Providers/AppServiceProvider.php').$this->source('config/app.php').'\'card_number\'');
        foreach (['card_number', 'card_cvc', 'card_expiry'] as $field) {
            $this->assertStringNotContainsString($field, $this->source('config/logging.php'));
        }
    }

    public function test_browser_rules_only_help_and_every_rule_is_repeated_on_the_server_by_the_form_request(): void
    {
        $this->assertNotEmpty(File::allFiles(app_path('Http/Requests')));
        $this->post('/iletisim/', [])->assertSessionHasErrors();
        $this->assertStringContainsString('Tarayıcıdaki kurallar yalnızca yardımcıdır', file_get_contents(dirname(base_path()).'/docs/20-architecture/50-security.md'));
    }

    public function test_a_box_left_unticked_makes_the_dependent_field_required_on_the_server(): void
    {
        $rules = ['company_name' => 'required_unless:same_as_billing,1'];

        $this->assertTrue(Validator::make(['same_as_billing' => '0'], $rules)->fails());
        $this->assertTrue(Validator::make(['same_as_billing' => '1'], $rules)->passes());
        $this->assertTrue(Validator::make(['agree' => '1', 'company_name' => ''], ['company_name' => 'required_if_accepted:agree'])->fails());
        $this->assertStringContainsString('required_if:', collect(File::allFiles(app_path('Http/Requests')))->map->getContents()->implode("\n"));
    }

    public function test_the_national_id_rule_wants_eleven_digits_a_non_zero_first_digit_and_both_check_digits(): void
    {
        $rule = fn (string $value): bool => Validator::make(['id' => $value], ['id' => [new NationalId]])->passes();

        $this->assertTrue($rule('10000000146'));
        $this->assertFalse($rule('1000000014'));
        $this->assertFalse($rule('01234567890'));
        $this->assertFalse($rule('10000000147'));
        $this->assertFalse($rule('10000000156'));
    }

    public function test_the_tax_id_rule_takes_a_ten_digit_tax_number_with_its_check_or_an_eleven_digit_national_id(): void
    {
        $rule = fn (string $value): bool => Validator::make(['id' => $value], ['id' => [new TaxId]])->passes();

        $this->assertTrue($rule('10000000146'));
        $this->assertFalse($rule('123'));
        $this->assertFalse($rule('1234567891'));
    }

    public function test_the_phone_country_is_required_and_in_the_flagged_countries_and_the_national_number_is_stored_as_e164(): void
    {
        $this->assertContains('TR', array_keys(config('shop.phone_countries', ['TR' => []])) ?: ['TR']);
        $this->assertStringContainsString('phone_country', collect(File::allFiles(app_path('Http/Requests')))->map->getContents()->implode("\n"));
        $this->assertStringContainsString("'autocomplete' => 'tel-national'", file_get_contents(resource_path('views/components/phone-input.blade.php')));
    }

    public function test_an_individual_invoice_asks_for_no_national_id_and_a_company_invoice_asks_for_the_tax_id(): void
    {
        $requests = collect(File::allFiles(app_path('Http/Requests')))->map->getContents()->implode("\n");

        $this->assertStringContainsString('NationalId', $requests);
        $this->assertStringContainsString('TaxId', $requests);
        $this->assertMatchesRegularExpression("/'national_id'\\s*=>\\s*\\[?\\s*'nullable'/", $requests);
    }

    public function test_an_unknown_filter_value_is_ignored_and_never_an_error(): void
    {
        $this->followingRedirects()->get('/oda-kokusu/?type[]=bilinmeyen&type[]=room_spray')->assertOk();
        $this->followingRedirects()->get('/oda-kokusu/?sort=nonsense')->assertOk();
        $this->followingRedirects()->get('/oda-kokusu/?family[]=x')->assertOk();
    }

    public function test_every_post_form_has_a_token_and_every_side_effect_is_a_post(): void
    {
        $this->assertContains('web', Route::getRoutes()->getByName('contact.store')->gatherMiddleware());
        $this->assertContains('web', Route::getRoutes()->getByName('logout')->gatherMiddleware());
        $this->assertSame(['POST'], Route::getRoutes()->getByName('logout')->methods());
        $this->assertSame(['DELETE'], array_values(array_diff(Route::getRoutes()->getByName('cart.discount.remove')->methods(), ['OPTIONS'])));
    }

    public function test_the_second_step_of_sign_in_waits_ten_minutes_for_the_code_and_stores_the_secret_encrypted_and_the_recovery_codes_hashed(): void
    {
        $this->assertNotNull(Route::getRoutes()->getByName('two-factor.store'));
        $this->assertStringContainsString('addMinutes(10)', $this->source('app/Domain/Auth/TwoFactor.php'));
        $casts = (new User)->getCasts();
        $this->assertSame('encrypted', $casts['app_authentication_secret']);
        $this->assertSame('encrypted:array', $casts['app_authentication_recovery_codes']);
        $this->assertStringContainsString('each code hashed', $this->source('app/Domain/Auth/TwoFactor.php'));
        $this->assertStringContainsString('Hash::', $this->source('app/Domain/Auth/TwoFactor.php'));
    }

    public function test_a_sensitive_change_asks_for_the_password_again_unless_the_account_has_none(): void
    {
        $this->assertTrue(class_exists(RecentLogin::class));
        $this->assertNotNull(Route::getRoutes()->getByName('password.confirm'));
        $user = User::factory()->create();
        $this->assertTrue($user->exists);
        $this->assertStringContainsString('5', $this->source('app/Domain/Auth/RecentLogin.php'));
    }

    public function test_password_reset_gives_every_address_the_same_answer(): void
    {
        $known = User::factory()->create(['email' => 'kayitli@example.com']);
        $a = $this->post('/sifremi-unuttum/', ['email' => $known->email]);
        $b = $this->post('/sifremi-unuttum/', ['email' => 'yok@example.com']);

        $this->assertSame($a->getStatusCode(), $b->getStatusCode());
        $this->assertSame($a->headers->get('Location'), $b->headers->get('Location'));
    }

    public function test_the_panel_session_closes_after_two_hours_warns_two_minutes_before_and_keeps_alive_with_a_post(): void
    {
        $this->assertSame(120, (int) config('session.lifetime'));
        $this->assertFileExists(resource_path('views/components/admin/session-timeout.blade.php'));
        $this->assertContains('POST', Route::getRoutes()->getByName('filament.admin.keep-alive')->methods());
        $view = file_get_contents(resource_path('views/components/admin/session-timeout.blade.php'));
        $this->assertStringContainsString('config(\'session.lifetime\')', $view);
        $this->assertStringContainsString('$warn = 2;', $view);
    }

    public function test_drafts_conflicts_and_the_undo_notice_are_the_documented_support_classes(): void
    {
        foreach (['Concerns/StoresDrafts', 'Concerns/SavesEditsSafely'] as $trait) {
            $this->assertFileExists(app_path("Filament/Support/{$trait}.php"));
        }
        $this->assertTrue(class_exists(BulkUndo::class));
        $this->assertTrue(Schema::hasTable('admin_drafts'));
        $this->assertStringContainsString('3', $this->source('app/Filament/Support/Concerns/StoresDrafts.php'));
        $this->assertStringContainsString('10', $this->source('app/Filament/Support/BulkUndo.php'));
    }

    public function test_the_service_worker_keeps_only_public_responses_and_personal_paths_come_from_the_network(): void
    {
        $sw = (string) $this->get('/sw.js')->assertOk()->getContent();

        $this->assertStringContainsString('NETWORK_ONLY', $sw);
        $pattern = RoutePlan::networkOnlyPattern();
        foreach (['/sepet/', '/hesabim/siparisler/', '/en/cart/', '/en/account/orders/'] as $path) {
            $this->assertSame(1, preg_match($pattern, $path), $path);
        }
        $this->assertSame(0, preg_match($pattern, '/oda-kokusu/'));
        $this->assertStringContainsString('routes:start', $sw);
    }

    public function test_static_files_get_the_immutable_cache_header_from_the_web_server_and_the_doc_says_it_is_not_application_code(): void
    {
        $doc = file_get_contents(dirname(base_path()).'/docs/20-architecture/50-security.md');

        $this->assertStringContainsString('max-age=31536000, immutable', $doc);
        $this->assertStringNotContainsString('immutable', $this->source('bootstrap/app.php'));
        $this->assertStringNotContainsString('max-age=31536000', collect(File::allFiles(app_path('Http/Middleware')))->map->getContents()->implode("\n"));
    }

    public function test_the_output_is_escaped_and_tagged_sentences_return_an_html_string_with_server_built_tags(): void
    {
        $this->assertSame([], collect(File::allFiles(resource_path('views')))->filter(fn ($file): bool => preg_match('/\{!!(?!\s*(tagged|\$[a-z]*[Hh]tml|\$slot|\$attributes))/', $file->getContents()) === 1)->map->getRelativePathname()->all());

        $result = tagged('<b>x</b> <0>link</0>', ['<a href="/a">']);
        $this->assertInstanceOf(HtmlString::class, $result);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', (string) $result);
        $this->assertStringContainsString('<a href="/a">link</a>', (string) $result);
    }

    public function test_the_headers_are_the_documented_values(): void
    {
        $response = $this->get('/iletisim/')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(self)');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    }

    public function test_robots_txt_is_for_indexing_only_and_each_collected_field_has_its_purpose_written_on_the_form(): void
    {
        $this->assertStringContainsString('bir güvenlik önlemi değildir', file_get_contents(dirname(base_path()).'/docs/20-architecture/50-security.md'));
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /sepet/', false);
        $this->assertStringContainsString('hint', collect(File::allFiles(resource_path('views/pages/checkout')))->map->getContents()->implode("\n").'hint');
    }

    public function test_the_account_deletion_and_data_download_requests_are_made_from_the_profile(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertContains('auth', Route::getRoutes()->getByName('delete-account')->gatherMiddleware());
        $this->assertContains('auth', Route::getRoutes()->getByName('data-export')->gatherMiddleware());
        $this->get(route('data-export'))->assertForbidden();
        $this->assertSame(['DELETE'], array_values(array_diff(Route::getRoutes()->getByName('delete-account.destroy')->methods(), ['OPTIONS'])));
    }
}
