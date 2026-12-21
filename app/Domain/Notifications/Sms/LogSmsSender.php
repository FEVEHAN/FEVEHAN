<?php

namespace App\Domain\Notifications\Sms;

use Illuminate\Support\Facades\Log;

/**
 * The SMS "provider" until a real one is chosen: the message goes to the
 * log (config automations.sms.log_channel, or the default channel), the
 * number masked but for its last four digits.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        $channel = config('automations.sms.log_channel');

        (is_string($channel) && $channel !== '' ? Log::channel($channel) : Log::getFacadeRoot())
            ->info('SMS', [
                'to' => self::mask($phone),
                'sender' => config('automations.sms.sender') ?? config('shop.brand'),
                'message' => $message,
            ]);
    }

    /** +905321234567 → +90••••••4567. */
    public static function mask(string $phone): string
    {
        $length = mb_strlen($phone);

        if ($length <= 7) {
            return str_repeat('•', $length);
        }

        return mb_substr($phone, 0, 3).str_repeat('•', $length - 7).mb_substr($phone, -4);
    }
}
