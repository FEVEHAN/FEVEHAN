<?php

namespace App\Listeners;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Events\ExchangeShipped;
use App\Events\ReturnApproved;
use App\Events\ReturnArrived;
use App\Events\ReturnCodeRenewed;
use App\Events\ReturnRefunded;
use App\Events\ReturnRejected;
use App\Events\ReturnRequested;
use App\Mail\ExchangeShipped as ExchangeShippedMail;
use App\Mail\Refund;
use App\Mail\ReturnArrived as ReturnArrivedMail;
use App\Mail\ReturnLabel;
use App\Mail\ReturnReceived;
use App\Mail\ReturnRejected as ReturnRejectedMail;
use App\Models\ReturnRequest;
use App\Support\Localization\Locales;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Str;

/**
 * İade ve Değişim (40-automations.md): request received, code (e-mail
 * and SMS), exchange shipped, parcel arrived, refund, rejection with the
 * reason. Transactional: no consent needed.
 */
#[DeleteWhenMissingModels]
class SendReturnEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
        private AutomationSettings $settings,
    ) {}

    public function handleReturnRequested(ReturnRequested $event): void
    {
        $return = $event->returnRequest;

        $this->notifier->send('return-received', $this->email($return), new ReturnReceived($return), $return->user, 'return-received:'.$return->number);
    }

    public function handleReturnApproved(ReturnApproved $event): void
    {
        $this->sendCode($event->returnRequest);
    }

    public function handleReturnCodeRenewed(ReturnCodeRenewed $event): void
    {
        $this->sendCode($event->returnRequest, renewed: true);
    }

    private function sendCode(ReturnRequest $return, bool $renewed = false): void
    {
        $this->notifier->send('return-label', $this->email($return), new ReturnLabel($return, $renewed), $return->user, 'return-label:'.$return->number.':'.($return->return_code ?? 'pickup'));

        /* The order's phone is the buyer's: a gift's recipient gets the code by e-mail only. */
        if ($this->settings->enabled('returns', 'code_sms') && filled($return->return_code) && ! $return->isFromGiftReceipt()) {
            $locale = $return->order?->locale ?? $return->user?->locale ?? (string) config('app.locale');

            $message = Locales::in($locale, fn (): string => Str::ascii(__(':brand: İade kodunuz :code. :date tarihine kadar herhangi bir :carrier şubesine verin.', [
                'brand' => config('shop.brand'),
                'code' => $return->return_code,
                'date' => date_text($return->return_code_expires_at ?? now()->addDays((int) config('shop.return_code_days')), 'long'),
                'carrier' => config('shop.carriers.'.$return->carrier, $return->carrier ?? ''),
            ])));

            $this->notifier->sms('return-label', $return->order?->phone ?? $return->user?->phone, $message, $return->user, 'return-label-sms:'.$return->number.':'.$return->return_code);
        }
    }

    public function handleExchangeShipped(ExchangeShipped $event): void
    {
        $return = $event->returnRequest;

        $this->notifier->send('exchange-shipped', $this->email($return), new ExchangeShippedMail($return), $return->user, 'exchange-shipped:'.$return->number);
    }

    public function handleReturnArrived(ReturnArrived $event): void
    {
        $return = $event->returnRequest;

        $this->notifier->send('return-arrived', $this->email($return), new ReturnArrivedMail($return), $return->user, 'return-arrived:'.$return->number);
    }

    public function handleReturnRefunded(ReturnRefunded $event): void
    {
        $return = $event->returnRequest;

        $this->notifier->send('refund', $this->email($return), new Refund($return), $return->user, 'refund:'.$return->number);
    }

    public function handleReturnRejected(ReturnRejected $event): void
    {
        $return = $event->returnRequest;

        $this->notifier->send('return-rejected', $this->email($return), new ReturnRejectedMail($return, $event->reason), $return->user, 'return-rejected:'.$return->number);
    }

    /** The order's address (where its e-mails went), else the account's. */
    private function email(ReturnRequest $return): string
    {
        return $return->recipientEmail();
    }
}
