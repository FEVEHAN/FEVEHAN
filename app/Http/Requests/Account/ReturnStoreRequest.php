<?php

namespace App\Http\Requests\Account;

use App\Domain\Returns\ReturnWindow;
use App\Domain\Reviews\PhotoEncoder;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Rules\Iban;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The return form (pages_account.return_request): the lines (items[] with
 * the order line's id), the units of a line bought more than once
 * (quantities[line]), a reason per line (reasons[line], optional), up to
 * three photos of a damaged or wrong item, how it comes back
 * (return_method) and where the money goes (refund_method); for a room
 * spray line the statement that it is unopened (unopened[line]); for an
 * order paid by transfer or at the door whose money is asked back, the
 * IBAN and its holder (refund_iban, refund_account_holder). The window,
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
            'unopened' => ['nullable', 'array'],
            'unopened.*' => ['accepted'],
            'refund_iban' => [Rule::requiredIf($this->needsAccount()), 'nullable', 'string', 'max:40', new Iban],
            'refund_account_holder' => [Rule::requiredIf($this->needsAccount()), 'nullable', 'string', 'min:5', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'refund_iban.required' => __('IBAN’ı kontrol edin. Örnek: TR33 0006 1005 1978 6457 8413 26'),
            'refund_account_holder.*' => __('Hesap sahibinin adını ve soyadını yazın.'),
            'items.required' => __('İade etmek istediğiniz en az bir ürünü seçin.'),
            'items.min' => __('İade etmek istediğiniz en az bir ürünü seçin.'),
            'photos.max' => trans_choice('{1} En fazla :count fotoğraf ekleyebilirsiniz.|[0,*] En fazla :count fotoğraf ekleyebilirsiniz.', (int) (PhotoEncoder::MAX_FILES), ['count' => PhotoEncoder::MAX_FILES]),
            'photos.*.image' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'photos.*.mimes' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'photos.*.max' => __('Her fotoğraf en çok 10 MB olabilir.'),
            'photos.*.uploaded' => __('Her fotoğraf en çok 10 MB olabilir.'),
            'photos.*.file' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
            'photos.*.dimensions' => __('Fotoğraf okunamadı. JPEG, PNG ya da WebP biçiminde bir fotoğraf seçin.'),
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

    /**
     * The money goes back to a bank account the customer names: the order
     * was paid by transfer or at the door and the customer asked for the
     * money (not the gift card balance).
     */
    private function needsAccount(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order
            && $this->input('refund_method') === 'original'
            && (new ReturnWindow($order))->needsRefundAccount();
    }

    /** @return array{iban: string, holder: string}|null */
    public function account(): ?array
    {
        return $this->needsAccount()
            ? ['iban' => (string) $this->validated('refund_iban'), 'holder' => (string) $this->validated('refund_account_holder')]
            : null;
    }

    /** @return list<int> the lines the customer states are unopened */
    public function unopened(): array
    {
        return array_map(intval(...), array_keys((array) $this->validated('unopened', [])));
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
