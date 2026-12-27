<?php

namespace App\Http\Requests\Public;

use App\Domain\Notifications\MessagePreferences;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * E-mail preferences from the link at the foot of every marketing e-mail
 * (pages_system.py › unsubscribe; field names as the template's): the
 * campaign switch and how often, the reminder switches, or everything off
 * at once (unsubscribe_all, and the one-click unsubscribe of RFC 8058,
 * List-Unsubscribe=One-Click). No account needed: the signed link is the
 * permission, so an unsigned or altered address is refused (403).
 */
class EmailPreferencesRequest extends FormRequest
{
    /** Reminder switches of the form => their key in the stored preferences. */
    public const REMINDERS = [
        'notify_back_in_stock' => 'back_in_stock',
        'notify_price_drop' => 'price_drop',
        'notify_refill' => 'refill',
        'notify_occasions' => 'occasions',
        'notify_abandoned_cart' => 'abandoned_cart',
    ];

    public function authorize(): bool
    {
        return filled($this->query('t')) && $this->hasValidSignature();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unsubscribe_all' => ['sometimes', 'boolean'],
            'List-Unsubscribe' => ['sometimes', 'string', Rule::in(['One-Click'])],
            'marketing_email' => ['sometimes', 'boolean'],
            'marketing_frequency' => ['sometimes', 'string', Rule::in(MessagePreferences::FREQUENCIES)],
            ...collect(self::REMINDERS)->keys()->mapWithKeys(fn (string $field): array => [$field => ['sometimes', 'boolean']])->all(),
        ];
    }

    /** Everything off: the “Tüm Pazarlama E-postalarından Çık” button or a mail client's one-click unsubscribe. */
    public function unsubscribesAll(): bool
    {
        return $this->boolean('unsubscribe_all') || $this->isOneClick();
    }

    /** RFC 8058: the mail client posts List-Unsubscribe=One-Click to the List-Unsubscribe address. */
    public function isOneClick(): bool
    {
        return $this->input('List-Unsubscribe') === 'One-Click';
    }

    /**
     * The preferences as saved (an unticked switch is not sent, so it is off).
     *
     * @return array{marketing_email: bool, marketing_frequency: string, back_in_stock: bool, price_drop: bool, refill: bool, occasions: bool, abandoned_cart: bool}
     */
    public function preferences(): array
    {
        $all = ! $this->unsubscribesAll();

        return [
            'marketing_email' => $all && $this->boolean('marketing_email'),
            'marketing_frequency' => (string) $this->input('marketing_frequency', MessagePreferences::DEFAULTS['marketing_frequency']),
            ...collect(self::REMINDERS)->mapWithKeys(fn (string $key, string $field): array => [$key => $all && $this->boolean($field)])->all(),
        ];
    }
}
