<?php

namespace Tests\Feature\Mail;

use App\Mail\AccountDeleted;
use App\Mail\ActivateAccount;
use App\Mail\DataExportReady;
use App\Mail\KvkkRequestReceived;
use App\Mail\LoginCode;
use App\Mail\PasswordReset;
use App\Mail\VerifyEmail;
use App\Mail\Welcome;
use App\Models\DataExport;
use App\Models\KvkkRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Account e-mails (75-emails.md › Hesap) against the design system,
 * Turkish and English: Elif's account, her order ORD-2026-000318, her
 * data copy and KVKK application.
 */
class AccountMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(Carbon::parse('2026-12-16 10:00'));
    }

    /** Elif, writing in the given language (her links follow her language). */
    private function elif(string $locale = 'tr'): User
    {
        $user = User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
        $user->update(['locale' => $locale]);

        return $user;
    }

    /** The design system writes the reset link without its e-mail parameter (?t=ornek). */
    protected function normalizeUrl(string $url): string
    {
        $url = parent::normalizeUrl($url);

        return str_contains($url, '/sifre-yenile/') || str_contains($url, '/reset-password/')
            ? (string) preg_replace('/email=[^&]*&?/', '', $url)
            : $url;
    }

    public function test_welcome_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new Welcome($this->elif()));
        $this->assertMatchesDesign(new Welcome($this->elif('en')), 'en');
    }

    public function test_verify_email_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new VerifyEmail($this->elif()));
        $this->assertMatchesDesign(new VerifyEmail($this->elif('en')), 'en');
    }

    public function test_activate_account_matches_the_design_system(): void
    {
        $order = Order::query()->where('number', 'ORD-2026-000318')->firstOrFail();

        $this->assertMatchesDesign(new ActivateAccount($this->elif(), $order));
        $this->assertMatchesDesign(new ActivateAccount($this->elif('en'), $order->fresh()), 'en');
    }

    public function test_password_reset_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new PasswordReset($this->elif(), 'broker-token'));
        $this->assertMatchesDesign(new PasswordReset($this->elif('en'), 'broker-token'), 'en');
    }

    public function test_password_reset_links_the_broker_token_for_the_address(): void
    {
        $html = (new PasswordReset($this->elif(), 'broker-token'))->render();

        $this->assertStringContainsString('href="https://fevehan.com/sifre-yenile/?t=broker-token&amp;email=elif.demir%40fevehan.com"', $html);
    }

    public function test_login_code_matches_the_design_system_and_keeps_the_code_out_of_the_subject(): void
    {
        $mail = new LoginCode('elif.demir@fevehan.com', '482913', $this->elif());

        $this->assertMatchesDesign($mail);
        $this->assertMatchesDesign(new LoginCode('elif.demir@fevehan.com', '482913', $this->elif('en')), 'en');
        $this->assertStringNotContainsString('482', $mail->subjectLine().$mail->preheader());
    }

    public function test_data_export_ready_matches_the_design_system(): void
    {
        $expires = Carbon::parse('2026-12-23 23:59');
        DataExport::query()->forceCreate([
            'user_id' => $this->elif()->id, 'token' => 'export-token', 'path' => 'exports/elif.zip',
            'size' => 184 * 1024, 'ready_at' => now(), 'expires_at' => $expires,
        ]);

        $this->assertMatchesDesign(new DataExportReady($this->elif(), 184 * 1024, $expires));
        $this->assertMatchesDesign(new DataExportReady($this->elif('en'), 184 * 1024, $expires), 'en');
    }

    public function test_kvkk_request_received_matches_the_design_system(): void
    {
        $request = KvkkRequest::factory()->create([
            'number' => 'KVKK-2026-000027', 'name' => 'Elif Demir', 'email' => 'elif.demir@fevehan.com',
            'requests' => ['delete'], 'reply_by' => 'email', 'created_at' => '2026-12-16 09:40',
        ]);

        $this->assertMatchesDesign(new KvkkRequestReceived($request));
        $this->assertMatchesDesign(new KvkkRequestReceived($request->fresh()), 'en');
    }

    public function test_account_deleted_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new AccountDeleted('elif.demir@fevehan.com', 'Elif', 'tr'));
        $this->assertMatchesDesign(new AccountDeleted('elif.demir@fevehan.com', 'Elif', 'tr'), 'en');
    }
}
