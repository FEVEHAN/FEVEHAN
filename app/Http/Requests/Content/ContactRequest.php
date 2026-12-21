<?php

namespace App\Http\Requests\Content;

use App\Domain\Content\ContactTopics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The contact form (pages_content.py › contact; field names as the
 * template's): topic (a code of ContactTopics), name, e-mail, an optional
 * order number (ORD-2026-000123, any case) and the message (2000
 * characters at most). Rules: docs/20-architecture/50-security.md.
 */
class ContactRequest extends FormRequest
{
    public const MESSAGE_LIMIT = 2000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $order = $this->text('order_number');

        $this->merge([
            'topic' => $this->text('topic'),
            'name' => $this->text('name'),
            'email' => $this->text('email'),
            'order_number' => $order === '' ? null : strtoupper($order),
            'message' => $this->text('message'),
            'product' => $this->text('product') ?: null,
        ]);
    }

    /** Back to the form itself when something needs fixing. */
    protected function getRedirectUrl(): string
    {
        return route('contact').'#ct-form';
    }

    /** A field as one trimmed text; a list sent in its place (name[]=…) counts as empty. */
    private function text(string $field): string
    {
        $value = $this->input($field);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', Rule::in(ContactTopics::codes())],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc'],
            'order_number' => ['nullable', 'string', 'max:20', 'regex:/^ORD-\d{4}-\d{6}$/'],
            'message' => ['required', 'string', 'max:'.self::MESSAGE_LIMIT],
            /* “Soru Sor” on a product page: the product the question is about (its slug). */
            'product' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'topic.required' => __('Bir konu seçin.'),
            'topic.in' => __('Bir konu seçin.'),
            'name.required' => __('Adınızı ve soyadınızı yazın.'),
            'name.max' => __('Ad soyad en fazla :max karakter olabilir.'),
            'email.required' => __('E-posta adresinizi yazın.'),
            'email.email' => __('Geçerli bir e-posta adresi yazın.'),
            'email.max' => __('Geçerli bir e-posta adresi yazın.'),
            'order_number.regex' => __('Sipariş numarasını ORD-2026-000123 biçiminde yazın.'),
            'order_number.max' => __('Sipariş numarasını ORD-2026-000123 biçiminde yazın.'),
            'message.required' => __('Mesajınızı yazın.'),
            'message.max' => __('Mesajınız en fazla :max karakter olabilir.'),
        ];
    }
}
