<?php

namespace App\Http\Requests\Forms;

use App\Domain\Content\BoxSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Build your own set (design-system/src/pages_services.py › box_builder):
 * items[] are the picked products (slugs in either language), exactly
 * the set's size of the products offered (App\Domain\Content\BoxSet), the
 * box and an optional note card. A wrong count is one error on items.
 */
class BoxBuilderRequest extends FormRequest
{
    private ?BoxSet $boxSet = null;

    public function authorize(): bool
    {
        return true;
    }

    /** Without JavaScript a refused set goes back to the builder, the picks kept (old input). */
    protected function getRedirectUrl(): string
    {
        return route('box-builder').'#box-form';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'gift_message' => filled($this->input('gift_message')) ? trim((string) $this->input('gift_message')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:50'],
            'items.*' => ['string', 'max:255'],
            'box_type' => ['required', Rule::in(BoxSet::BOX_TYPES)],
            'gift_message' => ['nullable', 'string', 'max:'.(int) config('shop.gift_wrap.note_chars', 200)],
        ];
    }

    /**
     * After the rules: the cleaned pick must fill the set exactly.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('items')) {
                    return;
                }

                $size = $this->boxSet()->size();

                if (count($this->slugs()) !== $size) {
                    $validator->errors()->add('items', trans_choice('{1} Setiniz için :count ürün seçin.|[0,*] Setiniz için :count ürün seçin.', (int) $size, ['count' => $size]));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $size = $this->boxSet()->size();

        return [
            'items.*' => trans_choice('{1} Setiniz için :count ürün seçin.|[0,*] Setiniz için :count ürün seçin.', (int) $size, ['count' => $size]),
            'box_type.*' => __('Bir kutu seçin.'),
            'gift_message.*' => __('Not en fazla :max karakter olabilir.', ['max' => (int) config('shop.gift_wrap.note_chars', 200)]),
        ];
    }

    /**
     * The picked products as Turkish slugs: offered ones only, each once, in order.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        return $this->boxSet()->clean(array_values((array) $this->input('items', [])));
    }

    /** The set's rules and products, read once per request. */
    public function boxSet(): BoxSet
    {
        return $this->boxSet ??= app(BoxSet::class);
    }
}
