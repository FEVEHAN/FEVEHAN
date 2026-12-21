<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * İletişim Tercihlerim (pages_account.communication): the commercial
 * message consents per channel (İYS: e-mail, SMS, call), the personal
 * reminders and the channel they come by. "Tüm Kampanya İletilerinden
 * Çık" (unsubscribe_all) turns every consent off at once.
 */
class CommunicationRequest extends FormRequest
{
    public const MARKETING = ['email' => 'marketing_email', 'sms' => 'marketing_sms', 'call' => 'marketing_phone'];

    public const REMINDERS = ['refill', 'back_in_stock', 'price_drop', 'occasions'];

    public const CHANNELS = ['email', 'sms', 'both'];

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
            'notify_channel' => ['nullable', Rule::in(self::CHANNELS)],
            'unsubscribe_all' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'notify_channel.*' => __('Listeden bir seçenek seçin.'),
            'marketing.*' => __('Listeden bir seçenek seçin.'),
            'notify.*' => __('Listeden bir seçenek seçin.'),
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
     * The reminder switches and their channel.
     *
     * @return array<string, bool|string>
     */
    public function reminders(): array
    {
        return collect(self::REMINDERS)
            ->mapWithKeys(fn (string $key): array => [$key => $this->boolean("notify.{$key}")])
            ->put('channel', (string) ($this->validated('notify_channel') ?? 'email'))
            ->all();
    }
}
