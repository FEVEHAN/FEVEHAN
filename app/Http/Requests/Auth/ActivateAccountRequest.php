<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The first password of an account an order opened (activate-account).
 * The address is the order's and is not taken from the form.
 */
class ActivateAccountRequest extends FormRequest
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
            'marketing_consent' => ['nullable'],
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
