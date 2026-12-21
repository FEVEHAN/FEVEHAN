<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Hesap Bilgilerim › Şifre (pages_account.profile): the current password
 * proves it is the customer (an account opened with an order has none
 * yet and sets its first one here), the new one is at least 8 characters
 * and not a leaked one; the other devices are signed out when the box
 * stays ticked.
 */
class ChangePasswordRequest extends FormRequest
{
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
            'current_password' => $this->user()?->hasPassword() ? ['required', 'string', 'current_password'] : ['exclude'],
            'password' => ['required', 'string', 'max:255', Credentials::newPassword()],
            'logout_other_devices' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => __('Mevcut şifrenizi yazın.'),
            'current_password.*' => __('Mevcut şifre doğru değil.'),
            ...Credentials::passwordMessages(),
        ];
    }
}
