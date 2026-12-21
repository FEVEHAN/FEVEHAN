<?php

namespace App\Http\Requests\Shop;

use App\Domain\Product\ProductLookup;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * “Gelince Haber Ver”: the buy box's form (#stok-bildirimi, the size
 * radios belong to it) and the shell's dialog (#stock-alert-form). The
 * product is named by its slug in either language.
 */
class StockAlertRequest extends FormRequest
{
    private ?Product $product = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product' => ['required', 'string', 'max:255'],
            'size' => ['nullable', 'string', 'max:40'],
            'email' => ['required', 'string', 'max:255', 'email:rfc,dns'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product.required' => __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'),
            'email.required' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'email.email' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'email.max' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('product')) {
                    return;
                }

                $this->product = app(ProductLookup::class)->bySlug((string) $this->input('product'));

                if ($this->product === null) {
                    $validator->errors()->add('product', __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'));
                }
            },
        ];
    }

    public function product(): Product
    {
        return $this->product ??= app(ProductLookup::class)->bySlug((string) $this->validated('product'));
    }

    /** The size chosen with the alert (the buy box's radios), if any. */
    public function variant(): ?ProductVariant
    {
        return app(ProductLookup::class)->variant($this->product(), $this->validated('size'));
    }
}
