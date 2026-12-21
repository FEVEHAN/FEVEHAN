<?php

namespace App\Http\Requests\Public;

use App\Models\ReturnRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A return from a gift receipt (pages_promo.py › gift_receipt, “Değiştir”
 * and “Bakiyeye Çevir”): the lines and units, the reason, the recipient's
 * own name and e-mail (the buyer is never told), and for an exchange the
 * size or scent wanted instead (same price).
 */
class GiftReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'email' => mb_strtolower(trim((string) $this->input('email', ''))),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['exchange', 'credit'])],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['integer'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:100'],
            'reasons' => ['nullable', 'array'],
            'reasons.*' => ['nullable', 'string', Rule::in(array_keys(ReturnRequest::REASONS))],
            'exchange' => ['nullable', 'array'],
            'exchange.*' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*' => __('Değiştirmek ya da iade etmek istediğiniz en az bir ürünü seçin.'),
            'name.*' => __('Adınızı ve soyadınızı yazın.'),
            'email.*' => __('Hediye kartını ve iade kodunu göndereceğimiz e-posta adresini yazın.'),
        ];
    }

    /** @return array<int, int> order item id => units */
    public function quantities(): array
    {
        $quantities = [];

        foreach ((array) $this->validated('items', []) as $itemId) {
            $quantities[(int) $itemId] = (int) ($this->validated('quantities.'.$itemId) ?? 1);
        }

        return $quantities;
    }

    /** @return array<int, string|null> */
    public function reasons(): array
    {
        return collect((array) $this->validated('reasons', []))
            ->mapWithKeys(fn (?string $reason, int|string $itemId): array => [(int) $itemId => $reason])
            ->all();
    }

    /** @return array<int, int> order item id => the variant wanted instead (exchange only) */
    public function exchange(): array
    {
        if ($this->validated('mode') !== 'exchange') {
            return [];
        }

        return collect((array) $this->validated('exchange', []))
            ->filter()
            ->mapWithKeys(fn (int|string $variantId, int|string $itemId): array => [(int) $itemId => (int) $variantId])
            ->only(array_keys($this->quantities()))
            ->all();
    }
}
