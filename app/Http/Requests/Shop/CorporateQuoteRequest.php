<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;

/**
 * The corporate gift quote form (pages_promo.py › corporate_gifts; field
 * names as the template's): company and contact, the order (quantity band,
 * delivery date, products, budget per person, logo print) and a note.
 * Rules: docs/20-architecture/50-security.md › Sunucu doğrulaması. The
 * phone is optional; when given it is checked against its country and kept
 * as E.164. The earliest delivery date is the first tier's lead time in
 * working days (config('shop.corporate_tiers')).
 */
class CorporateQuoteRequest extends FormRequest
{
    /** Quantity bands of the form and the quantity each one is saved as. */
    public const QUANTITIES = ['25-49' => 25, '50-99' => 50, '100-249' => 100, '250+' => 250];

    /** Products the buyer may tick. */
    public const PRODUCTS = ['room_spray', 'candle', 'reed_diffuser', 'discovery_set', 'gift_card'];

    public const MESSAGE_LIMIT = 1500;

    public function authorize(): bool
    {
        return true;
    }

    /** The earliest delivery day: today plus the shortest lead time, in working days. */
    public static function earliestDelivery(): string
    {
        $days = (int) (collect(config('shop.corporate_tiers'))->min('days') ?? 5);

        return today()->addWeekdays($days)->toDateString();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => filled($this->input('phone')) ? preg_replace('/[\s().-]+/', '', (string) $this->input('phone')) : null,
            'phone_country' => strtoupper((string) $this->input('phone_country', 'TR')),
            'budget_per_person' => filled($this->input('budget_per_person')) ? trim((string) $this->input('budget_per_person')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $countries = array_keys((array) config('shop.phone_countries') + (array) config('shop.phone_countries_more'));

        return [
            'company' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255', 'email:rfc,dns'],
            'phone_country' => ['required', Rule::in($countries)],
            'phone' => ['nullable', 'string', 'max:20', 'phone:phone_country'],
            'quantity' => ['required', Rule::in(array_keys(self::QUANTITIES))],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:'.self::earliestDelivery(), 'before_or_equal:+1 year'],
            'products' => ['nullable', 'array', 'max:'.count(self::PRODUCTS)],
            'products.*' => ['string', Rule::in(self::PRODUCTS)],
            'budget_per_person' => ['nullable', 'string', 'max:20', 'regex:/^((TRY|₺)\s*)?\d{1,3}([.,\s]?\d{3})*([.,]\d{1,2})?\s*(TL|TRY|₺)?$/iu'],
            'logo_print' => ['sometimes', 'accepted'],
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_LIMIT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company.required' => __('Firma adını yazın.'),
            'company.max' => __('Firma adı en fazla :max karakter olabilir.'),
            'name.required' => __('Adınızı ve soyadınızı yazın.'),
            'name.max' => __('Ad soyad en fazla :max karakter olabilir.'),
            'email.required' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'email.email' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'email.max' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'phone_country.required' => __('Listeden bir seçenek seçin.'),
            'phone_country.in' => __('Listeden bir seçenek seçin.'),
            'phone.phone' => __('Telefon numarasını kontrol edin; seçtiğiniz ülke koduna uymuyor.'),
            'phone.max' => __('Telefon numarasını kontrol edin; seçtiğiniz ülke koduna uymuyor.'),
            'quantity.required' => __('Kaç adet hediye düşündüğünüzü seçin.'),
            'quantity.in' => __('Listeden bir seçenek seçin.'),
            'delivery_date.date' => __('Teslim tarihini gün, ay ve yıl olarak seçin.'),
            'delivery_date.after_or_equal' => trans_choice('{1} En erken :days iş günü sonrası.|[0,*] En erken :days iş günü sonrası.', (int) (collect(config('shop.corporate_tiers'))->min('days') ?? 5), ['days' => (int) (collect(config('shop.corporate_tiers'))->min('days') ?? 5)]),
            'delivery_date.before_or_equal' => __('Teslim tarihi en fazla bir yıl sonrası olabilir.'),
            'products.*.in' => __('Listeden bir seçenek seçin.'),
            'budget_per_person.regex' => __('Kişi başı bütçeyi rakamla yazın. Örnek: 750 TL'),
            'budget_per_person.max' => __('Kişi başı bütçeyi rakamla yazın. Örnek: 750 TL'),
            'message.max' => __('Not en fazla :max karakter olabilir.'),
        ];
    }

    /** The phone as E.164 (+902120000000), or null. */
    public function phoneE164(): ?string
    {
        $phone = $this->validated('phone');

        return filled($phone) ? (new PhoneNumber((string) $phone, (string) $this->validated('phone_country')))->formatE164() : null;
    }

    /** The budget per person in kuruş: "750 TL" → 75000, "1.250" → 125000. */
    public function budgetInKurus(): ?int
    {
        $budget = $this->validated('budget_per_person');

        if (blank($budget)) {
            return null;
        }

        $amount = preg_replace('/^\s*(TRY|₺)\s*|\s*(TL|TRY|₺)$/iu', '', (string) $budget);

        if (preg_match('/^(.*)[.,](\d{1,2})$/', (string) $amount, $parts) === 1 && preg_match('/[.,\s]\d{3}$/', (string) $amount) !== 1) {
            return (int) preg_replace('/\D/', '', $parts[1]) * 100 + (int) str_pad($parts[2], 2, '0');
        }

        return (int) preg_replace('/\D/', '', (string) $amount) * 100;
    }

    /** The quantity band's lower bound (the quantity the quote is saved with). */
    public function quantity(): int
    {
        return self::QUANTITIES[(string) $this->validated('quantity')];
    }
}
