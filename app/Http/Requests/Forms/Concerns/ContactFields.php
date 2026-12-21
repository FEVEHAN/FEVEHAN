<?php

namespace App\Http\Requests\Forms\Concerns;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * The contact block every form on the services pages shares: name, e-mail
 * and the phone in one box with its country (x-phone-input posts phone and
 * phone_country). Rules: docs/20-architecture/50-security.md › Sunucu
 * doğrulaması. The phone may be a landline (a shop, an office), so it is
 * checked against its country only; it is stored E.164.
 *
 * @mixin FormRequest
 */
trait ContactFields
{
    /** Trims the contact fields and reduces the phone to its national digits. */
    protected function prepareContactFields(): void
    {
        $country = strtoupper(trim((string) $this->input('phone_country', 'TR')));

        $this->merge([
            'name' => filled($this->input('name')) ? trim((string) $this->input('name')) : $this->input('name'),
            'email' => filled($this->input('email')) ? trim((string) $this->input('email')) : $this->input('email'),
            'phone_country' => $country,
            'phone' => filled($this->input('phone')) ? self::nationalNumber((string) $this->input('phone'), $country) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function contactRules(bool $phoneRequired = false): array
    {
        $countries = array_keys((array) config('shop.phone_countries') + (array) config('shop.phone_countries_more'));

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255', app()->isProduction() ? 'email:rfc,dns' : 'email:rfc'],
            'phone_country' => ['required', Rule::in($countries)],
            'phone' => [$phoneRequired ? 'required' : 'nullable', 'string', 'max:20', (new Phone)->countryField('phone_country')],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function contactMessages(): array
    {
        return [
            'name.required' => __('Adınızı ve soyadınızı yazın.'),
            'name.*' => __('Ad soyad en fazla :max karakter olabilir.', ['max' => 120]),
            'email.*' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'phone_country.*' => __('Listeden bir seçenek seçin.'),
            'phone.required' => __('Telefon numaranızı yazın.'),
            'phone.*' => __('Telefon numarasını kontrol edin; seçtiğiniz ülke koduna uymuyor.'),
            'phone.'.Phone::class => __('Telefon numarasını kontrol edin; seçtiğiniz ülke koduna uymuyor.'),
        ];
    }

    /**
     * The contact columns of a form record: name, e-mail, the phone as E.164.
     *
     * @return array{name: string, email: string, phone: string|null}
     */
    public function contact(): array
    {
        $phone = $this->validated('phone');

        return [
            'name' => (string) $this->validated('name'),
            'email' => mb_strtolower((string) $this->validated('email')),
            'phone' => filled($phone) ? (new PhoneNumber((string) $phone, (string) $this->validated('phone_country')))->formatE164() : null,
        ];
    }

    /**
     * The national number as typed into the one box: digits only; for
     * Türkiye without the trunk 0 and without a pasted +90
     * ("0212 000 00 00" → "2120000000").
     */
    public static function nationalNumber(string $phone, string $country): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $dial = ltrim((string) (config('shop.phone_countries')[$country] ?? config('shop.phone_countries_more')[$country] ?? ''), '+');

        if ($dial !== '' && str_starts_with(ltrim($phone), '+') && str_starts_with($digits, $dial)) {
            $digits = substr($digits, strlen($dial));
        }

        if ($country === 'TR') {
            if (strlen($digits) === 12 && str_starts_with($digits, '90')) {
                $digits = substr($digits, 2);
            }

            $digits = ltrim($digits, '0');
        }

        return $digits;
    }
}
