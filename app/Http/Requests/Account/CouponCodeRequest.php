<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Coupons › "Kod Ekle": a code from an e-mail or a campaign. The code is
 * compared in upper case without spaces (coupons are stored that way).
 */
class CouponCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'coupon_code' => mb_strtoupper(preg_replace('/\s+/u', '', (string) $this->input('coupon_code')) ?? ''),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'coupon_code' => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'coupon_code.required' => __('Kupon kodunu yazın.'),
            'coupon_code.*' => __('Bu kodla geçerli bir kupon bulamadık.'),
        ];
    }

    public function code(): string
    {
        return (string) $this->input('coupon_code');
    }
}
