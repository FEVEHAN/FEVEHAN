<?php

namespace App\Http\Requests\Account;

use App\Domain\Reviews\PhotoEncoder;
use App\Models\ReturnRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The return form (pages_account.return_request): the lines (items[] with
 * the order line's id), the units of a line bought more than once
 * (quantities[line]), a reason per line (reasons[line], optional), up to
 * three photos of a damaged or wrong item, how it comes back
 * (return_method) and where the money goes (refund_method). The window,
 * the units left and the lines that never return online are checked
 * against the order (ReturnRequestService).
 */
class ReturnStoreRequest extends FormRequest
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
            'reasons' => ['nullable', 'array'],
            'reasons.*' => ['nullable', 'string', Rule::in(array_keys(ReturnRequest::REASONS))],
            'photos' => ['nullable', 'array', 'max:'.PhotoEncoder::MAX_FILES],
            'photos.*' => ['file', 'image', 'mimes:'.implode(',', PhotoEncoder::EXTENSIONS), 'max:'.PhotoEncoder::MAX_KILOBYTES, 'dimensions:max_width=12000,max_height=12000'],
            'return_method' => ['required', 'string', Rule::in(array_keys(ReturnRequest::RETURN_METHODS))],
            'refund_method' => ['required', 'string', Rule::in(array_keys(ReturnRequest::REFUND_TO))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => __('İade etmek istediğiniz en az bir ürünü seçin.'),
            'items.min' => __('İade etmek istediğiniz en az bir ürünü seçin.'),
            'photos.max' => __('En fazla :count fotoğraf ekleyebilirsiniz.', ['count' => PhotoEncoder::MAX_FILES]),
            'photos.*.image' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'photos.*.mimes' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'photos.*.max' => __('Her fotoğraf en çok 10 MB olabilir.'),
        ];
    }

    /**
     * The units asked back per line: a checked line returns the units
     * chosen for it, or one.
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        $chosen = (array) $this->validated('quantities', []);
        $units = [];

        foreach ((array) $this->validated('items') as $id) {
            $units[(int) $id] = max(1, (int) ($chosen[$id] ?? 1));
        }

        return $units;
    }

    /** @return array<int, string|null> */
    public function reasons(): array
    {
        $reasons = [];

        foreach ((array) $this->validated('reasons', []) as $id => $reason) {
            $reasons[(int) $id] = filled($reason) ? (string) $reason : null;
        }

        return $reasons;
    }
}
