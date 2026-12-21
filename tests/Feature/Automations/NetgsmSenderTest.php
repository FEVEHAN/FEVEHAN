<?php

namespace Tests\Feature\Automations;

use App\Domain\Notifications\Sms\LogSmsSender;
use App\Domain\Notifications\Sms\NetgsmSender;
use App\Domain\Notifications\Sms\SmsException;
use App\Domain\Notifications\Sms\SmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The Netgsm SMS provider: the request it makes and how it reads the answer. */
class NetgsmSenderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'automations.sms.driver' => 'netgsm',
            'automations.sms.sender' => 'ORNEKTICARET',
            'automations.sms.netgsm' => ['usercode' => '8501234567', 'password' => 'secret'],
        ]);
    }

    public function test_the_driver_setting_picks_the_provider(): void
    {
        $this->assertInstanceOf(NetgsmSender::class, app(SmsSender::class));

        config(['automations.sms.driver' => 'log']);
        $this->assertInstanceOf(LogSmsSender::class, app(SmsSender::class));
    }

    public function test_a_message_goes_with_the_number_without_the_country_code(): void
    {
        Http::fake(['api.netgsm.com.tr/*' => Http::response('00 123456789')]);

        app(SmsSender::class)->send('+905321234567', 'Doğrulama kodunuz: 482913');

        Http::assertSent(fn (Request $request): bool => $request['gsmno'] === '5321234567'
            && $request['message'] === 'Doğrulama kodunuz: 482913'
            && $request['msgheader'] === 'ORNEKTICARET'
            && $request['dil'] === 'TR'
            && $request['usercode'] === '8501234567');
    }

    public function test_a_refusal_is_raised_with_its_meaning(): void
    {
        Http::fake(['api.netgsm.com.tr/*' => Http::response('30')]);

        $this->expectException(SmsException::class);
        $this->expectExceptionMessage('Kullanıcı kodu ya da şifre hatalı');

        app(SmsSender::class)->send('+905321234567', 'Merhaba');
    }

    public function test_missing_credentials_never_reach_the_network(): void
    {
        Http::fake();
        config(['automations.sms.netgsm.password' => null]);

        try {
            app(SmsSender::class)->send('+905321234567', 'Merhaba');
            $this->fail('An SmsException was expected.');
        } catch (SmsException) {
            Http::assertNothingSent();
        }
    }

    public function test_the_number_is_made_national(): void
    {
        $this->assertSame('5321234567', NetgsmSender::national('+90 532 123 45 67'));
        $this->assertSame('5321234567', NetgsmSender::national('05321234567'));
        $this->assertSame('5321234567', NetgsmSender::national('5321234567'));
    }
}
