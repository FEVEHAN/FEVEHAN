<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use App\Http\Requests\Auth\Concerns\AuthFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sign in with e-mail and password (pages_account.login). The limiter
 * "login" counts the tries per address and per connection; a refused
 * sign-in is answered without saying which field was wrong.
 */
class LoginRequest extends FormRequest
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
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', ...self::emailRules()],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Credentials::emailMessages() + [
            'password.required' => __('Şifrenizi yazın.'),
            'password.*' => __('Şifrenizi yazın.'),
        ];
    }

    /** @return array{email: string, password: string} */
    public function credentials(): array
    {
        return ['email' => (string) $this->validated('email'), 'password' => (string) $this->validated('password')];
    }
}
