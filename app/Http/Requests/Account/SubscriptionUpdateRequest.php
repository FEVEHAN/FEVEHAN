<?php

namespace App\Http\Requests\Account;

use App\Domain\Subscriptions\SubscriptionManager;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One change to a subscription (pages_account.subscriptions): the button
 * pressed says which: skip_next, send_now, resume, cancel (with an
 * optional reason), or the dialog's field: interval (months) or
 * pause_months.
 */
class SubscriptionUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'skip_next' => ['nullable', 'boolean'],
            'send_now' => ['nullable', 'boolean'],
            'resume' => ['nullable', 'boolean'],
            'cancel' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', Rule::in(array_keys(SubscriptionManager::CANCEL_REASONS))],
            'interval' => ['nullable', 'integer', Rule::in(array_map('intval', (array) config('shop.subscription.intervals')))],
            'pause_months' => ['nullable', 'integer', Rule::in(SubscriptionManager::PAUSE_MONTHS)],
        ];
    }

    /** skip, send_now, resume, cancel, interval, pause; null when the form asks for nothing. */
    public function action(): ?string
    {
        return match (true) {
            $this->boolean('cancel') => 'cancel',
            $this->boolean('skip_next') => 'skip',
            $this->boolean('send_now') => 'send_now',
            $this->boolean('resume') => 'resume',
            $this->filled('pause_months') => 'pause',
            $this->filled('interval') => 'interval',
            default => null,
        };
    }
}
