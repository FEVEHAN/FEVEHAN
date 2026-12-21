<?php

namespace App\Http\Requests\Auth;

use App\Domain\Auth\Credentials;
use App\Domain\Auth\PersonName;
use App\Http\Requests\Auth\Concerns\AuthFields;
use App\Http\Requests\Forms\Concerns\ContactFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Register (pages_account.register; 50-security.md › Sunucu doğrulaması):
 * Ad Soyad (two words at least), the address once, an optional mobile
 * number (a Turkish one is a mobile: 5xx), a password of 8 characters or
 * more, the agreement accepted; the marketing consent is optional and
 * separate.
 */
class RegisterRequest extends FormRequest
{
    use AuthFields, ContactFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();
        $country = strtoupper(trim((string) $this->input('phone_country', 'TR')));

        $this->merge([
            'name' => is_string($this->input('name')) ? trim((string) preg_replace('/\s+/u', ' ', (string) $this->input('name'))) : $this->input('name'),
            'phone_country' => $country,
            'phone' => filled($this->input('phone')) ? self::nationalNumber((string) $this->input('phone'), $country) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $countries = array_keys((array) config('shop.phone_countries') + (array) config('shop.phone_countries_more'));

        return [
            'name' => ['required', 'string', 'max:120', PersonName::RULE],
            'email' => ['required', ...self::emailRules(), Rule::unique('users', 'email')],
            'phone_country' => ['required', Rule::in($countries)],
            'phone' => array_values(array_filter([
                'nullable',
                'string',
                'max:20',
                $this->input('phone_country') === 'TR' ? 'regex:/^5\d{9}$/' : null,
                (new Phone)->countryField('phone_country'),
            ])),
            'password' => ['required', 'string', 'max:255', Credentials::newPassword()],
            'marketing_consent' => ['nullable'],
            'accept_terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return Credentials::emailMessages() + Credentials::passwordMessages() + [
            'name.required' => __('Adınızı ve soyadınızı yazın.'),
            'name.regex' => __('Adınızı ve soyadınızı birlikte yazın. Örnek: Elif Demir'),
            'name.*' => __('Ad soyad en fazla :max karakter olabilir.', ['max' => 120]),
            'email.unique' => __('Bu adresle bir hesap var. Giriş yapın ya da şifrenizi yenileyin.'),
            'phone_country.*' => __('Listeden bir seçenek seçin.'),
            'phone.regex' => __('Cep telefonu numarası 5 ile başlar ve 10 hanedir. Örnek: 532 000 00 00'),
            'phone.*' => __('Telefon numarasını kontrol edin; seçtiğiniz ülke koduna uymuyor.'),
            'accept_terms.accepted' => __('Devam etmek için üyelik sözleşmesini onaylayın.'),
        ];
    }

    /** The phone as E.164, or null. */
    public function phoneE164(): ?string
    {
        $phone = $this->validated('phone');

        return filled($phone) ? (new PhoneNumber((string) $phone, (string) $this->validated('phone_country')))->formatE164() : null;
    }
}
