<?php

namespace App\Http\Requests\Forms;

use App\Http\Requests\Forms\Concerns\ContactFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A space scenting survey request (route space-scenting.store): who to call,
 * the business, where and how large the place is, a note. The page itself
 * sends visitors to the contact form or WhatsApp; this form takes the same
 * request from any other place that posts it (a campaign page, the panel's
 * embed). The phone is required: the survey is arranged by phone.
 */
class SpaceScentingRequest extends FormRequest
{
    use ContactFields;

    public const NOTE_LIMIT = 1000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareContactFields();
        $this->merge([
            'company' => filled($this->input('company')) ? trim((string) $this->input('company')) : $this->input('company'),
            'city' => filled($this->input('city')) ? trim((string) $this->input('city')) : null,
            'area_m2' => filled($this->input('area_m2')) ? preg_replace('/[\s.,]+/', '', (string) $this->input('area_m2')) : null,
            'note' => filled($this->input('note')) ? trim((string) $this->input('note')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->contactRules(phoneRequired: true),
            'company' => ['required', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:80'],
            'area_m2' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_LIMIT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->contactMessages(),
            'company.required' => __('Firma unvanını yazın.'),
            'company.*' => __('Firma unvanı en fazla :max karakter olabilir.', ['max' => 160]),
            'city.*' => __('Şehir en fazla :max karakter olabilir.', ['max' => 80]),
            'area_m2.*' => __('Alanı metrekare olarak rakamla yazın.'),
            'note.*' => __('Not en fazla :max karakter olabilir.', ['max' => self::NOTE_LIMIT]),
        ];
    }

    /**
     * The rest of the form, kept on the record by field name.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $area = $this->validated('area_m2');

        return [
            'city' => $this->validated('city'),
            'area_m2' => filled($area) ? (int) $area : null,
            'note' => $this->validated('note'),
            'phone_country' => $this->validated('phone_country'),
        ];
    }
}
