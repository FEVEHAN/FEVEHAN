<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Mail\Support\SignedLinks;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * KVKK veri kopyası hazır (indirme bağlantısı). Olay: DataExportRequested (iş bitince).
 *
 * Design system: design-system/emails/data-export-ready.html (75-emails.md).
 */
class DataExportReady extends ShopMailable
{
    public function __construct(
        public User $user,
        public int $bytes,
        public ?CarbonInterface $expiresAt = null,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Veri Kopyanız Hazır');
    }

    public function preheader(): string
    {
        return __('Bağlantı :count gün geçerlidir.', ['count' => SignedLinks::DATA_EXPORT_DAYS]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        return [
            'downloadUrl' => SignedLinks::dataExport($this->user),
            'size' => MailText::fileSize($this->bytes),
            'downloadBy' => date_text($this->expiresAt ?? now()->addDays(SignedLinks::DATA_EXPORT_DAYS)),
        ];
    }
}
