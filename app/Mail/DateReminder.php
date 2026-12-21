<?php

namespace App\Mail;

use App\Models\Reminder;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Özel gün ya da kişisel tarih yaklaşıyor: müşterinin seçtiği gün sayısı kala, her tarih için bir kez (İzinli). Otomasyon: reminders:send.
 *
 * The heading names the day and how long is left ("Annemin Doğum Günü:
 * 7 Gün Kaldı"; "Yarın", "Bugün" at the end), never inflecting the
 * customer's own title.
 *
 * Design system: design-system/emails/date-reminder.html (75-emails.md).
 */
class DateReminder extends ShopMailable
{
    public function __construct(
        public User $user,
        public Reminder $reminder,
        public CarbonInterface $date,
        public int $daysLeft,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return match (true) {
            $this->daysLeft <= 0 => __(':title: Bugün', ['title' => $this->title()]),
            $this->daysLeft === 1 => __(':title: Yarın', ['title' => $this->title()]),
            default => __(':title: :days Gün Kaldı', ['title' => $this->title(), 'days' => $this->daysLeft]),
        };
    }

    public function preheader(): string
    {
        return __(':date için hediye seçmenin tam zamanı.', ['date' => date_text($this->date, 'month')]);
    }

    public function isMarketing(): bool
    {
        return true;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        $day = date_text($this->date, 'month');

        return [
            'title' => $this->title(),
            'day' => $day,
            'daySuffix' => tr_suffix($day),
            'today' => $this->daysLeft <= 0,
        ];
    }

    private function title(): string
    {
        return (string) ($this->reminder->occasion?->name ?? $this->reminder->title);
    }
}
