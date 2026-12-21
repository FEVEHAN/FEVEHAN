<?php

namespace App\Http\Requests\Checkout;

use App\Domain\Auth\Credentials;
use Illuminate\Foundation\Http\FormRequest;

/**
 * “Şifremi Kaydet” on the order confirmation (pages_checkout.py ›
 * confirmation): the first password of the account the order opened. The
 * e-mail is the order's, shown read-only for password managers; it is not
 * taken from the form.
 */
class PasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:255', Credentials::newPassword()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Credentials::passwordMessages();
    }
}
