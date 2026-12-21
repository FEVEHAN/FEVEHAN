<?php

namespace App\Http\Requests\Forms;

use App\Http\Requests\Forms\Concerns\ContactFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A job application (route careers.store): the position (empty for an
 * open application), the applicant, a short note and the CV (PDF or Word,
 * 5 MB at most; kept on the private disk). The phone is optional.
 */
class CareersRequest extends FormRequest
{
    use ContactFields;

    /** Largest CV, kilobytes. */
    public const CV_MAX_KB = 5120;

    public const MESSAGE_LIMIT = 2000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareContactFields();
        $this->merge([
            'position' => filled($this->input('position')) ? trim((string) $this->input('position')) : null,
            'message' => filled($this->input('message')) ? trim((string) $this->input('message')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'position' => ['nullable', 'string', 'max:120'],
            ...$this->contactRules(),
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_LIMIT],
            'cv' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:'.self::CV_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'position.*' => __('Pozisyon en fazla :max karakter olabilir.', ['max' => 120]),
            ...$this->contactMessages(),
            'message.*' => __('Not en fazla :max karakter olabilir.', ['max' => self::MESSAGE_LIMIT]),
            'cv.required' => __('Özgeçmişinizi ekleyin.'),
            'cv.mimes' => __('Özgeçmişinizi PDF ya da Word dosyası olarak ekleyin.'),
            'cv.max' => __('Özgeçmiş en çok 5 MB olabilir.'),
            'cv.*' => __('Özgeçmişinizi PDF ya da Word dosyası olarak ekleyin.'),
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
            'position' => $this->validated('position'),
            'message' => $this->validated('message'),
            'phone_country' => $this->validated('phone_country'),
        ];
    }
}
