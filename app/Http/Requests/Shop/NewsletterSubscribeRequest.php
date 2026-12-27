<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * The newsletter sign-up (pages_promo.py › newsletter; the footer and the
 * launch page post the same fields): the address, an optional first name
 * and the commercial electronic message consent (İYS), which is required.
 */
class NewsletterSubscribeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The footer form keeps its own errors: the page it sits on may have other "email" fields.
        if ($this->input('form') === 'footer') {
            $this->errorBag = 'footer';
        }

        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email'))),
            'first_name' => filled($this->input('first_name')) ? trim((string) $this->input('first_name')) : null,
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().($this->errorBag === 'footer' ? '#ft-news' : '');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255', 'email:rfc,dns'],
            'first_name' => ['nullable', 'string', 'max:60'],
            'marketing_consent' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => __('E-posta adresinizi yazın.'),
            'email.*' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'first_name.*' => __('Adınız en fazla 60 karakter olabilir.'),
            'marketing_consent.*' => __('Abone olmak için ticari elektronik ileti iznini onaylayın.'),
        ];
    }
}
