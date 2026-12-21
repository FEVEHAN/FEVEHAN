<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\User;
use App\Models\UserDevice;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Güvenlik: e-posta adresi değişti; eski adrese gider. Olay: EmailChanged.
 *
 * The new address is masked (e•••@fevehan.com): the old mailbox may no
 * longer be the customer's. Without a device from the event, the
 * account's most recently used device stands in.
 *
 * Design system: design-system/emails/email-changed.html (75-emails.md).
 */
class EmailChanged extends ShopMailable
{
    /** Days within which the shop can put the old address back. */
    public const UNDO_DAYS = 7;

    public function __construct(
        public User $user,
        public string $oldEmail,
        public ?string $device = null,
        public ?CarbonInterface $changedAt = null,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('E-posta Adresiniz Değişti');
    }

    public function preheader(): string
    {
        return __('Bu değişikliği siz yapmadıysanız bize hemen yazın.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->oldEmail, $this->user->full_name)];
    }

    protected function data(): array
    {
        $recent = $this->device === null ? $this->user->devices()->latest('last_login_at')->latest('id')->first() : null;
        $device = $this->device ?? ($recent instanceof UserDevice ? $recent->name : null);

        return [
            'maskedEmail' => MailText::maskEmail((string) $this->user->email),
            'undoDays' => self::UNDO_DAYS,
            'details' => array_values(array_filter([
                [__('Tarih'), MailText::dateTime($this->changedAt ?? now())],
                filled($device) ? [__('Cihaz'), $device] : null,
            ])),
        ];
    }
}
