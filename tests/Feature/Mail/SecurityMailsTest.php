<?php

namespace Tests\Feature\Mail;

use App\Mail\EmailChanged;
use App\Mail\NewDeviceLogin;
use App\Mail\PasskeyAdded;
use App\Mail\PasswordChanged;
use App\Mail\TwoFactorEnabled;
use App\Models\User;
use App\Models\UserDevice;
use Carbon\CarbonImmutable;

/**
 * Security notices (75-emails.md › Güvenlik) against the design system,
 * Turkish and English.
 */
class SecurityMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00'));
    }

    private function elif(): User
    {
        return User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
    }

    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-16 '.$time);
    }

    public function test_new_device_login_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new NewDeviceLogin($this->elif(), 'Safari · iPhone', 'İzmir, Türkiye', $this->at('21:42')));
        $this->assertMatchesDesign(new NewDeviceLogin($this->elif(), 'Safari · iPhone', 'Izmir, Türkiye', $this->at('21:42')), 'en');
    }

    public function test_password_changed_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new PasswordChanged($this->elif(), 'Safari, iPhone', 'İstanbul', $this->at('14:32')));
        $this->assertMatchesDesign(new PasswordChanged($this->elif(), 'Safari, iPhone', 'Istanbul', $this->at('14:32')), 'en');
    }

    public function test_password_changed_falls_back_to_the_latest_device(): void
    {
        $elif = $this->elif();
        UserDevice::query()->forceCreate([
            'user_id' => $elif->id, 'token_hash' => sha1('device'), 'name' => 'Safari, iPhone',
            'ip_address' => '127.0.0.1', 'location' => 'TR|İstanbul', 'last_login_at' => $this->at('14:00'),
        ]);

        $this->assertMatchesDesign(new PasswordChanged($elif, changedAt: $this->at('14:32')));
    }

    public function test_email_changed_goes_to_the_old_address_and_matches_the_design_system(): void
    {
        $mail = new EmailChanged($this->elif(), 'elif.eski@fevehan.com', 'Chrome, Windows', $this->at('14:40'));

        $this->assertTrue($mail->hasTo('elif.eski@fevehan.com'));
        $this->assertMatchesDesign($mail);
        $this->assertMatchesDesign(new EmailChanged($this->elif(), 'elif.eski@fevehan.com', 'Chrome, Windows', $this->at('14:40')), 'en');
    }

    public function test_passkey_added_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new PasskeyAdded($this->elif(), 'iCloud Anahtar Zinciri', 'Safari · MacBook', $this->at('10:05')));
        $this->assertMatchesDesign(new PasskeyAdded($this->elif(), 'iCloud Keychain', 'Safari · MacBook', $this->at('10:05')), 'en');
    }

    public function test_two_factor_enabled_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new TwoFactorEnabled($this->elif()));
        $this->assertMatchesDesign(new TwoFactorEnabled($this->elif()), 'en');
    }
}
