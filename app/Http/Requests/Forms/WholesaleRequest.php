<?php

namespace App\Http\Requests\Forms;

use App\Http\Requests\Forms\Concerns\ContactFields;
use App\Rules\TaxId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The wholesale application (design-system/src/pages_services.py ›
 * wholesale; field names as the template's): the company with its tax
 * details, the shop, the person in charge. The phone is required here.
 */
class WholesaleRequest extends FormRequest
{
    use ContactFields;

    /** Shop types of the form's list. */
    public const STORE_TYPES = ['concept', 'home', 'gift', 'hotel', 'online'];

    public function authorize(): bool
    {
        return true;
    }

    /** Back to the form itself when something needs fixing. */
    protected function getRedirectUrl(): string
    {
        return route('wholesale').'#ws-form';
    }

    protected function prepareForValidation(): void
    {
        $this->prepareContactFields();
        $this->merge([
            'company' => filled($this->input('company')) ? trim((string) $this->input('company')) : $this->input('company'),
            'tax_number' => preg_replace('/\D+/', '', (string) $this->input('tax_number')) ?: null,
            'tax_office' => filled($this->input('tax_office')) ? trim((string) $this->input('tax_office')) : $this->input('tax_office'),
            'website' => filled($this->input('website')) ? trim((string) $this->input('website')) : $this->input('website'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:160'],
            'tax_number' => ['required', 'string', new TaxId],
            'tax_office' => ['required', 'string', 'max:80'],
            'store_type' => ['required', Rule::in(self::STORE_TYPES)],
            'website' => ['required', 'string', 'max:255'],
            ...$this->contactRules(phoneRequired: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company.required' => __('Firma unvanını yazın.'),
            'company.*' => __('Firma unvanı en fazla :max karakter olabilir.', ['max' => 160]),
            'tax_number.required' => __('Vergi numarasını yazın.'),
            'tax_office.required' => __('Vergi dairesini yazın.'),
            'tax_office.*' => __('Vergi dairesi en fazla :max karakter olabilir.', ['max' => 80]),
            'store_type.*' => __('Listeden bir seçenek seçin.'),
            'website.required' => __('Mağazanızın adresini ya da web sitesini yazın.'),
            'website.*' => __('Adres en fazla :max karakter olabilir.', ['max' => 255]),
            ...$this->contactMessages(),
        ];
    }

    /**
     * The rest of the form, kept on the record by field name.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [
            'tax_number' => $this->validated('tax_number'),
            'tax_office' => $this->validated('tax_office'),
            'store_type' => $this->validated('store_type'),
            'website' => $this->validated('website'),
            'phone_country' => $this->validated('phone_country'),
        ];
    }
}
