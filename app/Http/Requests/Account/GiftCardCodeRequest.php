<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Saved cards › "Bakiyeye Ekle": a gift card code as printed
 * (XXXX-XXXX-XXXX); spaces, missing hyphens and lower case are forgiven.
 */
class GiftCardCodeRequest extends FormRequest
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
            'gift_card_code' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'gift_card_code.required' => __('Hediye kartı kodunu yazın.'),
            'gift_card_code.*' => __('Bu kodla bir hediye kartı bulamadık. Kodu e-postadaki gibi yazın.'),
        ];
    }

    /** "hk7q 2m9x 4pld" → "HK7Q-2M9X-4PLD". */
    public function code(): string
    {
        $characters = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $this->input('gift_card_code'))) ?? '';

        return implode('-', str_split($characters, 4));
    }
}
