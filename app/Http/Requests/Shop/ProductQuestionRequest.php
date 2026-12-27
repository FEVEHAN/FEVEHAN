<?php

namespace App\Http\Requests\Shop;

use App\Domain\Product\ProductLookup;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A question about a product (“Soru Sor”): the product's slug, the
 * question, and who to answer: a guest leaves a name and an e-mail
 * address, a signed-in customer's own are used.
 */
class ProductQuestionRequest extends FormRequest
{
    /** The longest question kept. */
    public const QUESTION_LIMIT = 500;

    private ?Product $product = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'question' => is_string($this->input('question')) ? trim($this->input('question')) : $this->input('question'),
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $guest = $this->user() === null;

        return [
            'product' => ['required', 'string', 'max:255'],
            'question' => ['required', 'string', 'min:10', 'max:'.self::QUESTION_LIMIT],
            'name' => [$guest ? 'required' : 'nullable', 'string', 'max:80'],
            'email' => [$guest ? 'required' : 'nullable', 'string', 'max:255', 'email:rfc,dns'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product.required' => __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'),
            'question.required' => __('Sorunuzu yazın.'),
            'question.min' => __('Sorunuz en az :min karakter olmalı.'),
            'question.max' => __('Sorunuz en fazla :max karakter olabilir.'),
            'name.required' => __ctx('full_name', 'Adınızı yazın.'),
            'name.max' => __('Adınız en fazla :max karakter olabilir.'),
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
}
