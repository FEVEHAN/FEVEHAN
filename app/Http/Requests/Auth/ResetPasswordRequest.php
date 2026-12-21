<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use App\Http\Requests\Auth\Concerns\AuthFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A new password from the reset link (pages_account.reset_password): the
 * token and the address come hidden from the link, the password twice.
 */
class ResetPasswordRequest extends FormRequest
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
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', ...self::emailRules()],
            'password' => ['required', 'string', 'max:255', 'confirmed', Credentials::newPassword()],
            'logout_other_devices' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Credentials::passwordMessages() + [
            'token.*' => __('Bu bağlantı geçersiz. Yeni bir şifre yenileme bağlantısı isteyin.'),
            'email.*' => __('Bu bağlantı geçersiz. Yeni bir şifre yenileme bağlantısı isteyin.'),
        ];
    }
}
