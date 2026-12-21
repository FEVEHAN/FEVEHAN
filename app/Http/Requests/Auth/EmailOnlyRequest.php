<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use App\Http\Requests\Auth\Concerns\AuthFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A form that only asks for the address: forgotten password, a fresh
 * e-mail link (link-expired), a login code. The code form may come
 * without it (the address waiting in the session is used).
 */
class EmailOnlyRequest extends FormRequest
{
    use AuthFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $optional = $this->routeIs('verify-code.resend', 'en.verify-code.resend') && $this->has('resend');

        return [
            'email' => [$optional ? 'nullable' : 'required', ...self::emailRules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Credentials::emailMessages();
    }
}
