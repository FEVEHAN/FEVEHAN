<?php

namespace App\Http\Requests\Forms;

use App\Http\Requests\Forms\Concerns\ContactFields;
use App\Rules\NationalId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A data subject application under KVKK art. 11 (design-system/src/
 * pages_legal.py › kvkk_request; field names as the template's): identity
 * and contact, the notification address, the relation to us, what is
 * asked (requests[]), the explanation, optional documents (PDF or photo,
 * 10 MB each), how the answer is sent and the declaration. A foreign
 * national writes a passport number instead of the T.C. kimlik no.
 */
class KvkkApplicationRequest extends FormRequest
{
    use ContactFields;

    /** Relations of the form's list. */
    public const RELATIONS = ['customer', 'visitor', 'applicant', 'supplier', 'other'];

    /** The rights of KVKK art. 11, as the form's checkboxes. */
    public const REQUESTS = ['learn', 'info', 'purpose', 'recipients', 'correct', 'delete', 'notify', 'object', 'damages'];

    public const REPLY_BY = ['email', 'post'];

    public const DETAILS_LIMIT = 3000;

    /** Documents per application and the size of one, kilobytes. */
    public const ATTACHMENT_LIMIT = 5;

    public const ATTACHMENT_MAX_KB = 10240;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->prepareContactFields();
        $nationalId = strtoupper((string) preg_replace('/\s+/', '', (string) $this->input('national_id')));

        $this->merge([
            'national_id' => $nationalId !== '' ? $nationalId : null,
            'address' => filled($this->input('address')) ? trim((string) $this->input('address')) : $this->input('address'),
            'details' => filled($this->input('details')) ? trim((string) $this->input('details')) : $this->input('details'),
            'reply_by' => $this->input('reply_by') ?: 'email',
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $passport = preg_match('/[A-Z]/', (string) $this->input('national_id')) === 1;

        return [
            ...$this->contactRules(),
            'national_id' => $passport
                ? ['required', 'string', 'regex:/^[A-Z0-9]{6,11}$/']
                : ['required', 'string', new NationalId],
            'address' => ['required', 'string', 'max:500'],
            'relation' => ['required', Rule::in(self::RELATIONS)],
            'requests' => ['required', 'array', 'min:1'],
            'requests.*' => ['string', Rule::in(self::REQUESTS)],
            'details' => ['required', 'string', 'max:'.self::DETAILS_LIMIT],
            'attachments' => ['nullable', 'array', 'max:'.self::ATTACHMENT_LIMIT],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,heic', 'max:'.self::ATTACHMENT_MAX_KB],
            'reply_by' => ['required', Rule::in(self::REPLY_BY)],
            'declaration' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->contactMessages(),
            'national_id.required' => __('T.C. kimlik numaranızı yazın.'),
            'national_id.*' => __('Geçerli bir T.C. kimlik numarası girin.'),
            'address.required' => __('Tebligat adresinizi yazın.'),
            'address.*' => __('Adres en fazla :max karakter olabilir.', ['max' => 500]),
            'relation.*' => __('Listeden bir seçenek seçin.'),
            'requests.required' => __('En az bir talep seçin.'),
            'requests.*' => __('En az bir talep seçin.'),
            'details.required' => __('Talebinizi, ilgili sipariş ya da hesap bilgisiyle birlikte yazın.'),
            'details.*' => __('Açıklama en fazla :max karakter olabilir.', ['max' => self::DETAILS_LIMIT]),
            'attachments.max' => trans_choice('{1} En çok :max belge ekleyebilirsiniz.|[0,*] En çok :max belge ekleyebilirsiniz.', (int) (self::ATTACHMENT_LIMIT), ['max' => self::ATTACHMENT_LIMIT]),
            'attachments.*' => __('Belgeyi PDF ya da fotoğraf olarak ekleyin; en çok 10 MB.'),
            'reply_by.*' => __('Yanıtı nasıl almak istediğinizi seçin.'),
            'declaration.*' => __('Başvuruyu göndermek için beyanı onaylayın.'),
        ];
    }

    /**
     * The columns of the application (the files are added by the caller).
     *
     * @return array<string, mixed>
     */
    public function application(): array
    {
        return [
            ...$this->contact(),
            'national_id' => $this->validated('national_id'),
            'address' => $this->validated('address'),
            'relation' => $this->validated('relation'),
            'requests' => array_values(array_unique((array) $this->validated('requests'))),
            'details' => $this->validated('details'),
            'reply_by' => $this->validated('reply_by'),
            'declaration' => true,
        ];
    }
}
