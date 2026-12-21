<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\User;
use App\Models\UserDevice;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Güvenlik: geçiş anahtarı eklendi. Olay: PasskeyAdded.
 *
 * The key's name ("iCloud Anahtar Zinciri") shows when the caller knows
 * it; without a device, the account's most recently used one stands in
 * (a passkey is added in a signed-in session).
 *
 * Design system: design-system/emails/passkey-added.html (75-emails.md).
 */
class PasskeyAdded extends ShopMailable
{
    public function __construct(
        public User $user,
        public ?string $passkeyName = null,
        public ?string $device = null,
        public ?CarbonInterface $addedAt = null,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Geçiş Anahtarı Eklendi');
    }

    public function preheader(): string
    {
        return __('Bu işlemi siz yapmadıysanız anahtarı silin.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        $recent = $this->device === null ? $this->user->devices()->latest('last_login_at')->latest('id')->first() : null;
        $device = $this->device ?? ($recent instanceof UserDevice ? $recent->name : null);

        return [
            'details' => array_values(array_filter([
                filled($this->passkeyName) ? [__('Anahtar'), $this->passkeyName] : null,
                filled($device) ? [__('Eklendiği Cihaz'), $device] : null,
                [__('Zaman'), MailText::dateTime($this->addedAt ?? now())],
            ])),
        ];
    }
}
