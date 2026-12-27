<?php

namespace App\Http\Requests\Checkout;

use App\Domain\Cart\CartService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The cart form (pages_shop.py › cart_page): items[line][quantity], one
 * of remove / restore / move_to_wishlist (the line's key; restore the
 * removed line's token), the trial sizes (samples[], at most two), the
 * gift note (is_gift, gift_message, gift_receipt) and the points switch.
 */
class CartUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['sometimes', 'array'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:'.CartService::LINE_LIMIT],
            'remove' => ['nullable', 'integer'],
            'restore' => ['nullable', 'string', 'max:20'],
            'move_to_wishlist' => ['nullable', 'integer'],
            'samples' => ['sometimes', 'array', 'max:'.CartService::SAMPLE_LIMIT],
            'samples.*' => ['string', 'max:120'],
            'gift_message' => ['nullable', 'string', 'max:'.(int) config('shop.gift_wrap.note_chars', 200)],
            'is_gift' => ['nullable'],
            'gift_receipt' => ['nullable'],
            'use_points' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.quantity.*' => __('Adet 1 ile :max arasında olmalı.', ['max' => CartService::LINE_LIMIT]),
            'samples.max' => trans_choice('{1} En fazla :count deneme boyu seçebilirsiniz.|[0,*] En fazla :count deneme boyu seçebilirsiniz.', (int) (CartService::SAMPLE_LIMIT), ['count' => CartService::SAMPLE_LIMIT]),
            'samples.*' => __('Listeden bir seçenek seçin.'),
            'gift_message.*' => __('Not en fazla :max karakter olabilir.', ['max' => (int) config('shop.gift_wrap.note_chars', 200)]),
        ];
    }
}
