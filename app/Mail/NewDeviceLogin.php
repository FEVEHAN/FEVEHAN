<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Güvenlik: daha önce görülmeyen cihazdan giriş (kapatılamaz, izin gerekmez). Olay: NewDeviceLogin.
 *
 * Design system: design-system/emails/new-device-login.html (75-emails.md).
 */
class NewDeviceLogin extends ShopMailable
{
    public function __construct(
        public User $user,
        public string $device,
        public ?string $location = null,
        public ?CarbonInterface $signedInAt = null,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Hesabınıza Yeni Bir Cihazdan Girildi');
    }

    /** The device and the city only ("Safari · iPhone, İzmir"): the inbox preview is short. */
    public function preheader(): string
    {
        return filled($this->location)
            ? __(':device, :location. Siz değilseniz oturumu kapatın.', ['device' => $this->device, 'location' => Str::before($this->location, ',')])
            : __(':device. Siz değilseniz oturumu kapatın.', ['device' => $this->device]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        return [
            'details' => array_values(array_filter([
                [__('Cihaz'), $this->device],
                filled($this->location) ? [__('Konum (yaklaşık)'), $this->location] : null,
                [__('Zaman'), MailText::dateTime($this->signedInAt ?? now())],
            ])),
        ];
    }
}
