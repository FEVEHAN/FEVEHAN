<?php

namespace App\Http\Requests\Content;

use Illuminate\Foundation\Http\FormRequest;

/**
 * “Bu sayfa işinize yaradı mı?” (<x-helpful>): the button pressed sends
 * helpful=yes or helpful=no.
 */
class HelpfulRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'helpful' => ['required', 'string', 'in:yes,no'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'helpful.*' => __('Evet ya da Hayır’ı seçin.'),
        ];
    }

    public function isHelpful(): bool
    {
        return $this->validated('helpful') === 'yes';
    }
}
