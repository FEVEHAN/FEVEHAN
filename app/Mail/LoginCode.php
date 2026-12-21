<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Tek kullanımlık giriş kodu; kod konu satırına ve ön izleme metnine yazılmaz. Olay: LoginCodeRequested.
 *
 * Design system: design-system/emails/login-code.html (75-emails.md).
 */
class LoginCode extends ShopMailable
{
    /** Minutes a login code works (the auth flow sets LoginCode::expires_at the same). */
    public const VALID_MINUTES = 10;

    public function __construct(
        public string $email,
        public string $code,
        public ?User $user = null,
    ) {
        $this->locale($user?->locale ?? app()->getLocale());
    }

    public function subjectLine(): string
    {
        return __('Giriş Kodunuz');
    }

    public function preheader(): string
    {
        return __('Kod :count dakika geçerlidir. Kimseyle paylaşmayın.', ['count' => self::VALID_MINUTES]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->email, $this->user?->full_name)];
    }

    protected function data(): array
    {
        return [
            'displayCode' => self::readable($this->code),
            'validMinutes' => self::VALID_MINUTES,
        ];
    }

    /** "482913" → "482 913": six digits read in two groups. */
    private static function readable(string $code): string
    {
        $digits = (string) preg_replace('/\s+/', '', $code);

        return strlen($digits) === 6 ? substr($digits, 0, 3).' '.substr($digits, 3) : $code;
    }
}
