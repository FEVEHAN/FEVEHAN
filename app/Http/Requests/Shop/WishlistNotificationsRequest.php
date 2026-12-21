<?php

namespace App\Http\Requests\Shop;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * “Size Haber Verelim” on the wishlist (#bildirimler): the two switches
 * that are also in İletişim Tercihlerim, price drops and restocks of the
 * favourites. A switch left off is not sent.
 */
class WishlistNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'notify' => ['nullable', 'array'],
            'notify.price_drop' => ['nullable', 'boolean'],
            'notify.back_in_stock' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{price_drop: bool, back_in_stock: bool}
     */
    public function preferences(): array
    {
        return [
            'price_drop' => $this->boolean('notify.price_drop'),
            'back_in_stock' => $this->boolean('notify.back_in_stock'),
        ];
    }
}
