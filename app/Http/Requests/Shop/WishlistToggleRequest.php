<?php

namespace App\Http\Requests\Shop;

use App\Domain\Product\ProductLookup;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The heart (x-wishlist-button): a card's own form sends product=<slug>;
 * the buy box's button posts the buy form with formaction and sends
 * wishlist=<slug> beside the chosen size.
 */
class WishlistToggleRequest extends FormRequest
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
            'product' => ['nullable', 'required_without:wishlist', 'string', 'max:255'],
            'wishlist' => ['nullable', 'required_without:product', 'string', 'max:255'],
            'size' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product.required_without' => __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'),
            'wishlist.required_without' => __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->product = app(ProductLookup::class)->bySlug($this->slug());

                if ($this->product === null) {
                    $validator->errors()->add('product', __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'));
                }
            },
        ];
    }

    public function product(): Product
    {
        return $this->product ??= app(ProductLookup::class)->bySlug($this->slug());
    }

    /** The size chosen in the buy box when the heart was pressed there. */
    public function variant(): ?ProductVariant
    {
        return filled($this->input('wishlist')) ? app(ProductLookup::class)->variant($this->product(), $this->input('size')) : null;
    }

    private function slug(): string
    {
        return (string) ($this->input('wishlist') ?: $this->input('product'));
    }
}
