<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\LoginCodes;
use Illuminate\Foundation\Http\FormRequest;

/** The one-time code typed on verify-code: six digits (spaces and dashes pasted along are dropped). */
class LoginCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => preg_replace('/\D+/', '', (string) $this->input('code'))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:'.LoginCodes::LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => __('E-postanıza gelen :length haneli kodu yazın.', ['length' => LoginCodes::LENGTH]),
            'code.*' => __('Kod :length rakamdan oluşur; e-postadaki kodu yazın.', ['length' => LoginCodes::LENGTH]),
        ];
    }
}
