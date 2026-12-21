<?php

namespace App\Domain\Notifications\Sms;

/**
 * Sends one SMS. A provider (Netgsm, İleti Merkezi, Twilio …) is an
 * adapter of this interface; until one is chosen, LogSmsSender writes
 * the message to the log. Messages go through Notifier::sms(), which logs
 * them in notification_log and queues SendSms.
 */
interface SmsSender
{
    /**
     * @param  string  $phone  E.164 (+905321234567)
     *
     * @throws SmsException when the provider refuses the message
     */
    public function send(string $phone, string $message): void;
}
