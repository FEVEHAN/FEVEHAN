<?php

namespace App\Http\Requests\Shop;

use App\Models\GiftCard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The balance check (pages_promo.py › gift_card_balance): the code as
 * printed in the e-mail (XXXX-XXXX-XXXX, maxlength 14); spaces, missing
 * hyphens and lower case are forgiven.
 */
class GiftCardBalanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:14'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => __('Hediye kartı kodunu yazın.'),
            'code.*' => __('Bu kodla bir hediye kartı bulamadık. Kodu e-postadaki gibi yazın.'),
        ];
    }

    /** The code as stored ("HK7Q-2M9X-4PLD"), or null when it cannot be one. */
    public function code(): ?string
    {
        return GiftCard::normalizeCode((string) $this->input('code'));
    }
}
