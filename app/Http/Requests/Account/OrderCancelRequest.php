<?php

namespace App\Http\Requests\Account;

use App\Domain\Returns\OrderCancellation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The cancel form (pages_account.order_cancel): the lines to cancel
 * (items[], every line checked at first), the units of a line bought more
 * than once (quantities[line]) and an optional reason. The order itself is
 * authorised in the controller (OrderPolicy::cancel); what can still be
 * cancelled is checked against it (OrderCancellation).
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
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:100'],
            'reason' => ['nullable', 'string', Rule::in(array_keys(OrderCancellation::REASONS))],
        ];
    }

    /** @return array<int, int|null>  order item id => units; null: all of the line */
    public function units(): array
    {
        $quantities = (array) $this->validated('quantities', []);
        $units = [];

        foreach ((array) $this->validated('items') as $id) {
            $units[(int) $id] = isset($quantities[$id]) ? (int) $quantities[$id] : null;
        }

        return $units;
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
