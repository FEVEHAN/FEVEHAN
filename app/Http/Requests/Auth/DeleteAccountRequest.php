<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Hesabı Sil (pages_member.delete_account): the reason and a note are
 * optional; the current password proves it is the customer (an account
 * opened with an order and never given a password skips it) and the box
 * says what is lost was understood.
 */
class DeleteAccountRequest extends FormRequest
{
    public const REASONS = ['emails', 'price', 'other_account', 'privacy', 'experience', 'other'];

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
            'reason' => ['nullable', Rule::in(self::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
            'password' => $this->user()?->hasPassword() ? ['required', 'string', 'current_password'] : ['exclude'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.*' => __('Listeden bir seçenek seçin.'),
            'note.*' => __('En fazla :max karakter yazabilirsiniz.'),
            'password.required' => __('Mevcut şifrenizi yazın.'),
            'password.*' => __('Mevcut şifre doğru değil.'),
            'confirm.*' => __('Silinecekleri anladığınızı onaylayın.'),
        ];
    }
}
