<?php

namespace App\Http\Requests\Account;

use App\Enums\BillingType;
use App\Models\Place;
use App\Rules\NationalId;
use App\Rules\TaxId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * The account's address form (pages_account.address_form; x-address-fields
 * with plain names): who receives, province › district › neighbourhood
 * from the address data (each must sit inside the one before), the street
 * line, the mobile number in one box with its country (stored E.164), the
 * title and delivery note, the default and billing choices, and the
 * invoice details: an optional T.C. kimlik no. for a person, company,
 * tax office and tax number for a company (docs/20-architecture/50-security.md).
 */
class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $country = strtoupper(trim((string) $this->input('phone_country', 'TR')));

        $this->merge([
            'phone_country' => $country,
            'phone' => self::nationalNumber((string) $this->input('phone'), $country),
            'national_id' => preg_replace('/\D+/', '', (string) $this->input('national_id')) ?: null,
            'tax_number' => preg_replace('/\D+/', '', (string) $this->input('tax_number')) ?: null,
            'billing_type' => $this->input('billing_type') ?: BillingType::Individual->value,
            'is_default' => $this->boolean('is_default'),
            'is_billing' => $this->boolean('is_billing'),
            'e_invoice' => $this->boolean('e_invoice'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $countries = array_keys(config('shop.phone_countries', []) + config('shop.phone_countries_more', []));

        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')],
            'district_id' => ['required', 'integer', Rule::exists('districts', 'id')->where('city_id', $this->integer('city_id'))],
            'neighborhood_id' => ['required', 'integer', Rule::exists('places', 'id')->where('district_id', $this->integer('district_id'))],
            'address_line' => ['required', 'string', 'max:250'],
            'phone_country' => ['required', Rule::in($countries)],
            'phone' => array_values(array_filter([
                'required',
                'string',
                $this->input('phone_country') === 'TR' ? 'regex:/^5\d{9}$/' : null,
                (new Phone)->countryField('phone_country'),
            ])),
            'label' => ['nullable', 'string', 'max:40'],
            'delivery_note' => ['nullable', 'string', 'max:120'],
            'is_default' => ['boolean'],
            'is_billing' => ['boolean'],
            'billing_type' => ['required', Rule::enum(BillingType::class)],
            'national_id' => ['nullable', 'exclude_if:billing_type,corporate', 'string', new NationalId],
            'company' => ['exclude_unless:billing_type,corporate', 'required', 'string', 'max:150'],
            'tax_office' => ['exclude_unless:billing_type,corporate', 'required', 'string', 'max:80'],
            'tax_number' => ['exclude_unless:billing_type,corporate', 'required', 'string', new TaxId],
            'e_invoice' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $tooLong = __('En fazla :max karakter yazabilirsiniz.');

        return [
            'first_name.required' => __('Adınızı yazın.'),
            'first_name.*' => $tooLong,
            'last_name.required' => __('Soyadınızı yazın.'),
            'last_name.*' => $tooLong,
            'city_id.*' => __('İl seçin.'),
            'district_id.*' => __('İlçe seçin.'),
            'neighborhood_id.*' => __('Mahalle ya da köy seçin.'),
            'address_line.required' => __('Cadde, sokak, bina ve daire numarasını yazın.'),
            'address_line.*' => $tooLong,
            'phone.required' => __('Cep telefonu numaranızı yazın.'),
            'phone.*' => __('Geçerli bir cep telefonu numarası girin.'),
            'phone.'.Phone::class => __('Geçerli bir cep telefonu numarası girin.'),
            'phone_country.*' => __('Listeden bir ülke kodu seçin.'),
            'label.*' => $tooLong,
            'delivery_note.*' => $tooLong,
            'billing_type.*' => __('Fatura türünü seçin.'),
            'company.required' => __('Firma unvanını yazın.'),
            'company.*' => $tooLong,
            'tax_office.required' => __('Vergi dairesini yazın.'),
            'tax_office.*' => $tooLong,
            'tax_number.required' => __('Vergi numarasını yazın.'),
        ];
    }

    /**
     * The columns of an address row (the form's names → the table's).
     *
     * @return array<string, mixed>
     */
    public function addressAttributes(): array
    {
        $corporate = $this->input('billing_type') === BillingType::Corporate->value;
        $place = Place::query()->with('district')->find($this->integer('neighborhood_id'));

        return [
            /* The title is optional on the form; without one the card is named by its district ("Kadıköy"). */
            'title' => filled($this->input('label')) ? trim((string) $this->input('label')) : ($place?->district?->name ?? __('Adres')),
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'phone' => $this->phoneE164(),
            'phone_country' => $this->input('phone_country'),
            'city_id' => $this->integer('city_id'),
            'district_id' => $this->integer('district_id'),
            'place_id' => $place?->getKey(),
            'line' => trim((string) $this->input('address_line')),
            'postal_code' => $place?->postal_code,
            'delivery_note' => filled($this->input('delivery_note')) ? trim((string) $this->input('delivery_note')) : null,
            'billing_type' => $corporate ? BillingType::Corporate : BillingType::Individual,
            'national_id' => $corporate ? null : $this->input('national_id'),
            'company' => $corporate ? trim((string) $this->input('company')) : null,
            'tax_office' => $corporate ? trim((string) $this->input('tax_office')) : null,
            'tax_number' => $corporate ? $this->input('tax_number') : null,
            'e_invoice' => $corporate && $this->boolean('e_invoice'),
        ];
    }

    /** "+905320000000": the number as it is stored. */
    public function phoneE164(): string
    {
        return (new PhoneNumber((string) $this->input('phone'), (string) $this->input('phone_country')))->formatE164();
    }

    /**
     * The national number as typed into the one box: digits only; for
     * Türkiye without the trunk 0 and without a pasted +90
     * ("0532 000 00 00" → "5320000000").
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
