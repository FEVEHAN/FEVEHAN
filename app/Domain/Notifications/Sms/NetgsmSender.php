<?php

namespace App\Domain\Notifications\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Netgsm's HTTP API (config automations.sms.netgsm; the keys come from the
 * environment only). A transactional message (order, code, security): the
 * header is the company's approved sender name, Turkish characters are sent
 * as they are (dil=TR) and the İYS filter is off because none of these is a
 * commercial message. The answer "00 <id>" is a success; any other code is
 * refused with its meaning so the queue can retry or give up.
 */
class NetgsmSender implements SmsSender
{
    public const ENDPOINT = 'https://api.netgsm.com.tr/sms/send/get/';

    /** @var array<string, string> */
    private const REFUSALS = [
        '20' => 'Mesaj metni boş ya da çok uzun',
        '30' => 'Kullanıcı kodu ya da şifre hatalı',
        '40' => 'Mesaj başlığı (gönderici adı) tanımlı değil',
        '50' => 'İYS kontrollü gönderim yapılamıyor',
        '51' => 'İYS marka bilgisi yok',
        '70' => 'Parametreler hatalı',
        '80' => 'Gönderim sınırı aşıldı',
        '85' => 'Aynı mesaj kısa sürede tekrar gönderildi',
    ];

    public function send(string $phone, string $message): void
    {
        $settings = (array) config('automations.sms.netgsm');

        if (blank($settings['usercode'] ?? null) || blank($settings['password'] ?? null)) {
            throw new SmsException('Netgsm credentials are not set.');
        }

        try {
            $response = Http::timeout(15)->retry(1, 300, throw: false)->get(self::ENDPOINT, [
                'usercode' => $settings['usercode'],
                'password' => $settings['password'],
                'gsmno' => self::national($phone),
                'message' => $message,
                'msgheader' => config('automations.sms.sender') ?? config('shop.brand'),
                'dil' => 'TR',
                'iysfilter' => 0,
            ]);
        } catch (ConnectionException $exception) {
            throw new SmsException('Netgsm could not be reached.', previous: $exception);
        }

        $code = strtok(trim($response->body()), ' ');

        if ($code === '00' || $code === '01' || $code === '02') {
            return;
        }

        throw new SmsException('Netgsm refused the message ['.$code.']: '.(self::REFUSALS[$code] ?? 'Bilinmeyen yanıt').'.');
    }

    /** +905321234567 → 5321234567 (Netgsm takes the number without the country code). */
    public static function national(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return str_starts_with($digits, '90') && strlen($digits) === 12 ? substr($digits, 2) : ltrim($digits, '0');
    }
}
