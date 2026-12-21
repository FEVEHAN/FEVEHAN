<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use App\Domain\Auth\PersonName;
use App\Http\Requests\Forms\Concerns\ContactFields;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Hesap Bilgilerim › Kişisel Bilgiler and İletişim (pages_account.profile;
 * 50-security.md): Ad Soyad in one field (two words at least), an
 * optional birth date (16 or older), the e-mail (unique, checked against
 * DNS in production) and an optional mobile number with its country,
 * stored E.164.
 */
class ProfileUpdateRequest extends FormRequest
{
    use ContactFields;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $country = strtoupper(trim((string) $this->input('phone_country', 'TR')));

        $this->merge([
            'name' => trim((string) preg_replace('/\s+/u', ' ', (string) $this->input('name'))),
            'email' => Str::lower(trim((string) $this->input('email'))),
            'phone_country' => $country,
            'phone' => filled($this->input('phone')) ? self::nationalNumber((string) $this->input('phone'), $country) : null,
            'birth_date' => filled($this->input('birth_date')) ? $this->input('birth_date') : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $countries = array_keys((array) config('shop.phone_countries', []) + (array) config('shop.phone_countries_more', []));

        return [
            'name' => ['required', 'string', 'max:120', PersonName::RULE],
            'birth_date' => ['nullable', 'date', 'before_or_equal:-16 years', 'after:1900-01-01'],
            'email' => ['required', 'string', 'max:255', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc', Rule::unique(User::class, 'email')->ignore($this->user()?->getKey())],
            'phone_country' => ['required', Rule::in($countries)],
            'phone' => array_values(array_filter([
                'nullable',
                'string',
                'max:20',
                $this->input('phone_country') === 'TR' ? 'regex:/^5\d{9}$/' : null,
                (new Phone)->countryField('phone_country'),
            ])),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Adınızı ve soyadınızı yazın.'),
            'name.regex' => __('Adınızı ve soyadınızı birlikte yazın.'),
            'name.*' => __('Ad soyad en fazla :max karakter olabilir.', ['max' => 120]),
            'birth_date.before_or_equal' => __('Üyelik için 16 yaşından büyük olmanız gerekir.'),
            'birth_date.*' => __('Doğum tarihini kontrol edin.'),
            'email.unique' => __('Bu e-posta adresi başka bir hesapta kayıtlı.'),
            ...Credentials::emailMessages(),
            'phone_country.*' => __('Listeden bir ülke kodu seçin.'),
            'phone.*' => __('Geçerli bir cep telefonu numarası girin.'),
            'phone.'.Phone::class => __('Geçerli bir cep telefonu numarası girin.'),
        ];
    }

    /**
     * The users columns the form changes.
     *
     * @return array{first_name: string, last_name: string, birth_date: ?string, email: string, phone: ?string, phone_country: ?string}
     */
    public function profileAttributes(): array
    {
        $phone = $this->validated('phone');

        return PersonName::split((string) $this->validated('name')) + [
            'birth_date' => $this->validated('birth_date'),
            'email' => (string) $this->validated('email'),
            'phone' => filled($phone) ? (new PhoneNumber((string) $phone, (string) $this->validated('phone_country')))->formatE164() : null,
            'phone_country' => filled($phone) ? (string) $this->validated('phone_country') : null,
        ];
    }
}
