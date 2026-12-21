<?php

namespace App\Http\Requests\Forms;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * “Bana Haber Ver” on the early access page (design-system/src/
 * pages_services.py › early_access): the collection's key (notify) and,
 * for a guest, the e-mail to write to once the sale opens. A signed-in
 * member's own address is used.
 */
class EarlyAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'notify' => filled($this->input('notify')) ? trim((string) $this->input('notify')) : $this->input('notify'),
            'email' => filled($this->input('email')) ? trim((string) $this->input('email')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'notify' => ['required', 'string', 'max:40', 'alpha_dash:ascii'],
            'email' => [Rule::requiredIf($this->user() === null), 'nullable', 'string', 'max:255', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'notify.*' => __('Bu koleksiyon için bildirim alınamıyor.'),
            'email.*' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
        ];
    }

    /** The address to write to: the member's own, else the one typed. */
    public function recipient(): string
    {
        return mb_strtolower((string) ($this->user()?->email ?? $this->validated('email')));
    }
}
