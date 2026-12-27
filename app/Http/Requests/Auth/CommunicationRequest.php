<?php

namespace App\Http\Requests\Auth;

use App\Domain\Notifications\MessagePreferences;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * İletişim Tercihlerim (pages_account.communication): the commercial
 * message consents per channel (İYS: e-mail, SMS, call), how often the
 * campaign e-mails come and the personal reminders (e-mail; the same
 * switches as E-posta Tercihleri). "Tüm Kampanya İletilerinden Çık"
 * (unsubscribe_all) turns every consent off at once.
 */
class CommunicationRequest extends FormRequest
{
    public const MARKETING = ['email' => 'marketing_email', 'sms' => 'marketing_sms', 'call' => 'marketing_phone'];

    public const REMINDERS = ['refill', 'back_in_stock', 'price_drop', 'occasions', 'abandoned_cart'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'marketing' => ['nullable', 'array'],
            'marketing.*' => ['nullable', 'boolean'],
            'notify' => ['nullable', 'array'],
            'notify.*' => ['nullable', 'boolean'],
            'marketing_frequency' => ['nullable', 'string', Rule::in(MessagePreferences::FREQUENCIES)],
            'unsubscribe_all' => ['nullable', 'boolean'],
            'language' => ['nullable', 'string', Rule::in(Locales::all())],
        ];
    }

    /**
     * The language chosen for the messages (İletişim Dili): one of the
     * languages that are on; null when the field was not on the page (one
     * language on, or a staff account) or left as it was.
     */
    public function language(): ?string
    {
        $language = $this->validated('language');

        return is_string($language) && $language !== '' && ! $this->user()?->is_admin ? $language : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'marketing_frequency.*' => __('Listeden bir seçenek seçin.'),
            'marketing.*' => __('Listeden bir seçenek seçin.'),
            'notify.*' => __('Listeden bir seçenek seçin.'),
            'language.*' => __('Listeden bir dil seçin.'),
        ];
    }

    /**
     * The consent columns: every channel off with unsubscribe_all.
     *
     * @return array<string, bool>
     */
    public function consents(): array
    {
        $all = $this->boolean('unsubscribe_all');

        return collect(self::MARKETING)
            ->mapWithKeys(fn (string $column, string $channel): array => [$column => ! $all && $this->boolean("marketing.{$channel}")])
            ->all();
    }

    /**
     * The choices to keep: the reminder switches, and how often the
     * campaign e-mails come when the form asked it.
     *
     * @return array<string, bool|string>
     */
    public function preferences(): array
    {
        $frequency = $this->validated('marketing_frequency');

        return collect(self::REMINDERS)
            ->mapWithKeys(fn (string $key): array => [$key => $this->boolean("notify.{$key}")])
            ->when(filled($frequency), fn ($preferences) => $preferences->put('marketing_frequency', (string) $frequency))
            ->all();
    }
}
