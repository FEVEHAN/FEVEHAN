<?php

namespace App\Mail;

use App\Domain\Auth\VisitorLocation;
use App\Mail\Support\MailText;
use App\Models\User;
use App\Models\UserDevice;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Güvenlik: şifre değişti. Olay: PasswordChanged.
 *
 * Without a device or place the event did not carry, the account's most
 * recently used device (App\Domain\Auth\DeviceRecognizer) stands in: the
 * change was made in a signed-in session.
 *
 * Design system: design-system/emails/password-changed.html (75-emails.md).
 */
class PasswordChanged extends ShopMailable
{
    public function __construct(
        public User $user,
        public ?string $device = null,
        public ?string $location = null,
        public ?CarbonInterface $changedAt = null,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Şifreniz Değişti');
    }

    public function preheader(): string
    {
        return __('Bu değişikliği siz yapmadıysanız hemen şifrenizi sıfırlayın.');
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
        $location = $this->location ?? ($recent instanceof UserDevice ? VisitorLocation::label($recent->location, short: true) : null);

        return [
            'details' => array_values(array_filter([
                [__('Tarih'), MailText::dateTime($this->changedAt ?? now())],
                filled($device) ? [__('Cihaz'), $device] : null,
                filled($location) ? [__('Konum (yaklaşık)'), $location] : null,
            ])),
        ];
    }
}
