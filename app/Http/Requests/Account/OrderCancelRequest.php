<?php

namespace App\Http\Requests\Account;

use App\Domain\Returns\OrderCancellation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The cancel form (pages_account.order_cancel): the lines to cancel
 * (items[], every line checked at first) and an optional reason. The
 * order itself is authorised in the controller (OrderPolicy::cancel).
 */
class OrderCancelRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['integer', 'distinct'],
            'reason' => ['nullable', 'string', Rule::in(array_keys(OrderCancellation::REASONS))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => __('İptal etmek istediğiniz en az bir ürünü seçin.'),
            'items.min' => __('İptal etmek istediğiniz en az bir ürünü seçin.'),
        ];
    }
}
