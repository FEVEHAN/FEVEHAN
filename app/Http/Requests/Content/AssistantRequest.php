<?php

namespace App\Http\Requests\Content;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The assistant's forms (pages_content.py › assistant): a question
 * (message, 1000 characters at most) or a one-tap suggestion from the
 * composer, or an action on the conversation (“E-postama Gönder”: email,
 * “Konuşmayı Sil”: delete).
 */
class AssistantRequest extends FormRequest
{
    public const MESSAGE_LIMIT = 1000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            /* A browser sends each line break as two characters; the field counts one. */
            'message' => trim(str_replace(["\r\n", "\r"], "\n", (string) $this->input('message'))),
            'suggestion' => trim((string) $this->input('suggestion')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['nullable', 'string', Rule::in(['email', 'delete'])],
            'suggestion' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_LIMIT, Rule::requiredIf(fn (): bool => blank($this->input('action')) && blank($this->input('suggestion')))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => __('Bir soru yazın.'),
            'message.max' => __('Mesajınız en fazla :max karakter olabilir.'),
            'suggestion.max' => __('Bir soru yazın.'),
            'action.in' => __('Bu işlem yapılamadı.'),
        ];
    }

    /** The question asked: what was written, or the suggestion tapped. */
    public function question(): string
    {
        return filled($this->input('message')) ? (string) $this->input('message') : (string) $this->input('suggestion');
    }
}
