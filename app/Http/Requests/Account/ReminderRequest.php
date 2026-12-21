<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every form of the reminders page posts here (pages_member.reminders);
 * what was sent says which one it is:
 * - delete: a day's "Sil" (delete_reminder, its id);
 * - toggle: a day's "Açık" switch (reminder, active[id]);
 * - refill: a product's "Hatırlat" switch (refill_reminder, refill[slug]);
 * - save: "Yeni Hatırlatıcı" or its edit (title, date, remind_days_before,
 *   recipient, yearly; edit names the day being changed);
 * - occasions: "Önemli Günleri Kaydet" (occasions[key] for each one on).
 */
class ReminderRequest extends FormRequest
{
    /** Days before the date the e-mail can go: 3 days, 1 week, 2 weeks. */
    public const DAYS_BEFORE = [3, 7, 14];

    /** Who the day is for: the gift suggestions follow it. */
    public const RECIPIENTS = ['mother', 'father', 'partner', 'friend', 'colleague', 'other'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return 'delete'|'toggle'|'refill'|'save'|'occasions' */
    public function action(): string
    {
        return match (true) {
            $this->filled('delete_reminder') => 'delete',
            $this->filled('reminder') => 'toggle',
            $this->filled('refill_reminder') => 'refill',
            $this->has('title') || $this->has('date') => 'save',
            default => 'occasions',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match ($this->action()) {
            'delete' => ['delete_reminder' => ['required', 'integer']],
            'toggle' => ['reminder' => ['required', 'integer'], 'active' => ['nullable', 'array']],
            'refill' => ['refill_reminder' => ['required', 'integer'], 'refill' => ['nullable', 'array']],
            'save' => [
                'edit' => ['nullable', 'integer'],
                'title' => ['required', 'string', 'max:60'],
                'date' => array_values(array_filter([
                    'required',
                    'date_format:Y-m-d',
                    $this->boolean('yearly') ? null : 'after_or_equal:today',
                ])),
                'remind_days_before' => ['required', 'integer', Rule::in(self::DAYS_BEFORE)],
                'recipient' => ['nullable', Rule::in(self::RECIPIENTS)],
                'yearly' => ['nullable'],
            ],
            default => ['occasions' => ['nullable', 'array'], 'occasions.*' => ['nullable']],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => __('Hatırlatıcının ne için olduğunu yazın.'),
            'title.max' => __('En fazla :max karakter yazabilirsiniz.'),
            'date.required' => __('Bir tarih seçin.'),
            'date.date_format' => __('Bir tarih seçin.'),
            'date.after_or_equal' => __('Bir kez hatırlatılacak gün bugünden önce olamaz.'),
            'remind_days_before.*' => __('Ne zaman hatırlatacağımızı seçin.'),
            'recipient.*' => __('Listeden birini seçin.'),
        ];
    }
}
