<?php

namespace App\Http\Requests\Checkout;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\StorePickup;
use App\Enums\BillingType;
use App\Enums\PaymentMethod;
use App\Http\Requests\Account\AddressRequest;
use App\Models\Address;
use App\Models\City;
use App\Models\District;
use App\Models\Place;
use App\Rules\NationalId;
use App\Rules\TaxId;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * The checkout form (pages_checkout.py › checkout; docs/20-architecture/
 * 50-security.md › Sunucu doğrulaması). A guest gives the e-mail, the
 * delivery address with the mobile number (phone, phone_country); a
 * member picks a saved address (shipping_address_id) or writes a new one
 * (shipping[...], shipping[phone]). The invoice: individual (optional
 * T.C. kimlik no.) or corporate (company, tax office, tax number), at the
 * delivery address or another. Then the carrier, the gift, the payment
 * and the agreements. A cart of gift cards and tickets sends nothing: its
 * one address is the invoice's (decision 0169). Every error goes under its
 * own field (decision 0105): the messages are the design's own words.
 */
class CheckoutRequest extends FormRequest
{
    /** The wallet buttons (Hızlı Ödeme): the provider's page offers each; Apple Pay and Google Pay show on devices that can use them. */
    public const WALLETS = ['masterpass', 'bkm', 'iyzico', 'applepay', 'googlepay'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $member = $this->user() !== null;
        $phoneKey = $member ? 'shipping.phone' : 'phone';
        $countryKey = $member ? 'shipping.phone_country' : 'phone_country';
        $country = strtoupper(trim((string) $this->input($countryKey, 'TR'))) ?: 'TR';
        $shipping = (array) $this->input('shipping', []);
        $billing = (array) $this->input('billing', []);

        if ($member) {
            $shipping['phone_country'] = $country;
            $shipping['phone'] = filled($shipping['phone'] ?? null) ? AddressRequest::nationalNumber((string) $shipping['phone'], $country) : null;
        }

        $billing['national_id'] = preg_replace('/\D+/', '', (string) ($billing['national_id'] ?? '')) ?: null;
        $billing['tax_number'] = preg_replace('/\D+/', '', (string) ($billing['tax_number'] ?? '')) ?: null;

        $this->merge(array_filter([
            'email' => filled($this->input('email')) ? trim((string) $this->input('email')) : null,
            'phone_country' => $member ? null : $country,
            'phone' => ! $member && filled($this->input('phone')) ? AddressRequest::nationalNumber((string) $this->input('phone'), $country) : null,
            'shipping' => $shipping,
            'billing' => $billing,
            'billing_type' => $this->input('billing_type') === BillingType::Corporate->value ? BillingType::Corporate->value : BillingType::Individual->value,
            /* A wallet button (Hızlı Ödeme) pays by card at the provider's page, in one payment. */
            'payment_method' => filled($this->input('express')) ? PaymentMethod::Card->value : ($this->input('payment_method') ?: PaymentMethod::Card->value),
            'installments' => filled($this->input('express')) ? 1 : ($this->input('installments') ?: 1),
            'gift_receipt_email' => filled($this->input('gift_receipt_email')) ? trim((string) $this->input('gift_receipt_email')) : null,
        ], fn (mixed $value): bool => $value !== null));

        if ($this->shipsNothing()) {
            $this->merge(['billing_same_as_shipping' => '1']);
        }
    }

    /** A cart of gift cards and tickets: the address asked is the invoice's, there is no second one. */
    private function shipsNothing(): bool
    {
        $lines = app(CartService::class)->lines();

        return $lines->isNotEmpty() && $lines->every(fn (CartLine $line): bool => ! $line->isPhysical());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $member = $this->user() !== null;
        $savedAddress = $member && $this->savedAddressId() !== null;
        $newAddress = ! $savedAddress;
        $countries = array_keys((array) config('shop.phone_countries', []) + (array) config('shop.phone_countries_more', []));
        $separateBilling = ! $this->boolean('billing_same_as_shipping');
        $corporate = $this->input('billing_type') === BillingType::Corporate->value;
        $mobile = fn (string $country): array => array_values(array_filter([
            'string',
            $country === 'TR' ? 'regex:/^5\d{9}$/' : null,
        ]));

        $rules = [
            'email' => [$member ? 'nullable' : 'required', 'string', 'max:254', 'email:rfc'],
            'marketing_consent' => ['nullable'],
            'shipping_address_id' => ['nullable', 'string', 'max:20', $this->openCity(fn (mixed $value): mixed => $savedAddress ? Address::query()->whereKey((int) $value)->value('city_id') : null)],
            'shipping.first_name' => [Rule::requiredIf($newAddress), 'nullable', 'string', 'max:60'],
            'shipping.last_name' => [Rule::requiredIf($newAddress), 'nullable', 'string', 'max:60'],
            'shipping.city_id' => [Rule::requiredIf($newAddress), 'nullable', 'integer', Rule::exists('cities', 'id'), $this->openCity(fn (mixed $value): mixed => $newAddress ? $value : null)],
            'shipping.district_id' => [Rule::requiredIf($newAddress), 'nullable', 'integer', Rule::exists('districts', 'id')->where('city_id', (int) $this->input('shipping.city_id'))],
            'shipping.neighborhood_id' => [Rule::requiredIf($newAddress), 'nullable', 'integer', Rule::exists('places', 'id')->where('district_id', (int) $this->input('shipping.district_id'))],
            'shipping.address_line' => [Rule::requiredIf($newAddress), 'nullable', 'string', 'max:250'],
            'save_address' => ['nullable'],
            'billing_type' => ['required', Rule::enum(BillingType::class)],
            'billing.national_id' => ['nullable', 'exclude_if:billing_type,corporate', 'string', new NationalId],
            'billing.company_name' => [Rule::excludeIf(! $corporate), 'required', 'string', 'max:150'],
            'billing.tax_office' => [Rule::excludeIf(! $corporate), 'required', 'string', 'max:80'],
            'billing.tax_number' => [Rule::excludeIf(! $corporate), 'required', 'string', new TaxId],
            'billing.e_invoice' => ['nullable'],
            'billing_same_as_shipping' => ['nullable'],
            'billing.first_name' => [Rule::excludeIf(! $separateBilling), 'required', 'string', 'max:60'],
            'billing.last_name' => [Rule::excludeIf(! $separateBilling), 'required', 'string', 'max:60'],
            'billing.city_id' => [Rule::excludeIf(! $separateBilling), 'required', 'integer', Rule::exists('cities', 'id')],
            'billing.district_id' => [Rule::excludeIf(! $separateBilling), 'required', 'integer', Rule::exists('districts', 'id')->where('city_id', (int) $this->input('billing.city_id'))],
            'billing.neighborhood_id' => [Rule::excludeIf(! $separateBilling), 'required', 'integer', Rule::exists('places', 'id')->where('district_id', (int) $this->input('billing.district_id'))],
            'billing.address_line' => [Rule::excludeIf(! $separateBilling), 'required', 'string', 'max:250'],
            'shipping_method' => ['nullable', 'string', Rule::in([...array_keys((array) config('payments.carriers')), DeliveryPlan::PICKUP, ...(StorePickup::options() !== [] ? [StorePickup::METHOD] : [])])],
            'pickup_point' => ['nullable', 'required_if:shipping_method,'.DeliveryPlan::PICKUP, 'string', Rule::in(array_keys(DeliveryPlan::pickupPoints()))],
            'pickup_store' => ['nullable', 'required_if:shipping_method,'.StorePickup::METHOD, 'string', Rule::in(array_keys(StorePickup::options()))],
            'gift_wrap' => ['nullable'],
            'gift_message' => ['nullable', 'string', 'max:'.(int) config('shop.gift_wrap.note_chars', 200)],
            'delivery_day' => ['nullable', 'string', 'max:10'],
            'delivery_date' => ['nullable', 'required_if:delivery_day,other', 'date_format:Y-m-d'],
            'gift_receipt_email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class), function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === PaymentMethod::CashOnDelivery->value && $this->input('shipping_method') === StorePickup::METHOD) {
                    $fail(__('Mağazadan teslimde kapıda ödeme yapılamaz. Kartla ya da havaleyle ödeyin.'));
                }
            }],
            'installments' => ['nullable', 'integer', 'min:1', 'max:12'],
            'saved_card_id' => ['nullable', 'string', 'max:20'],
            'payment_token' => ['nullable', 'string', 'max:500'],
            'save_card' => ['nullable'],
            'use_points' => ['nullable'],
            'express' => ['nullable', Rule::in(self::WALLETS)],
            'ga_client_id' => ['nullable', 'string', 'max:40'],
            'accept_terms' => ['accepted'],
        ];

        if ($member) {
            $country = (string) $this->input('shipping.phone_country', 'TR');
            $rules['shipping.phone_country'] = [Rule::requiredIf($newAddress), 'nullable', Rule::in($countries)];
            $rules['shipping.phone'] = [Rule::requiredIf($newAddress), 'nullable', ...$mobile($country), (new Phone)->countryField('shipping.phone_country')];
        } else {
            $country = (string) $this->input('phone_country', 'TR');
            $rules['phone_country'] = ['required', Rule::in($countries)];
            $rules['phone'] = ['required', ...$mobile($country), (new Phone)->countryField('phone_country')];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $tooLong = __('En fazla :max karakter yazabilirsiniz.');
        $mobile = __('Cep telefonu 10 haneli olmalı ve 5 ile başlamalı. Örnek: 532 000 00 00');
        $address = fn (string $group): array => [
            "{$group}.first_name.required" => __('Adınızı yazın.'),
            "{$group}.first_name.*" => $tooLong,
            "{$group}.last_name.required" => __('Soyadınızı yazın.'),
            "{$group}.last_name.*" => $tooLong,
            "{$group}.city_id.required" => __('İl seçin.'),
            "{$group}.city_id.integer" => __('İl seçin.'),
            "{$group}.city_id.exists" => __('İl seçin.'),
            "{$group}.district_id.*" => __('İlçe seçin.'),
            "{$group}.neighborhood_id.*" => __('Mahalle ya da köy seçin.'),
            "{$group}.address_line.required" => __('Cadde, sokak, bina ve daire numarasını yazın.'),
            "{$group}.address_line.*" => $tooLong,
        ];

        return [
            'email.required' => __('E-posta adresinizi yazın.'),
            'email.*' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            ...$address('shipping'),
            ...$address('billing'),
            'phone.required' => __('Cep telefonu numaranızı yazın.'),
            'phone.*' => $mobile,
            'phone.'.Phone::class => $mobile,
            'phone_country.*' => __('Listeden bir ülke kodu seçin.'),
            'shipping.phone.required' => __('Cep telefonu numaranızı yazın.'),
            'shipping.phone.*' => $mobile,
            'shipping.phone.'.Phone::class => $mobile,
            'shipping.phone_country.*' => __('Listeden bir ülke kodu seçin.'),
            'billing_type.*' => __('Fatura türünü seçin.'),
            'billing.national_id.*' => __('T.C. kimlik numarası geçersiz. 11 haneyi kontrol edin.'),
            'billing.company_name.required' => __('Firma unvanını yazın.'),
            'billing.company_name.*' => $tooLong,
            'billing.tax_office.required' => __('Vergi dairesini yazın.'),
            'billing.tax_office.*' => $tooLong,
            'billing.tax_number.required' => __('Vergi numarasını yazın.'),
            'billing.tax_number.*' => __('Vergi numarası geçersiz. 10 haneyi kontrol edin.'),
            'shipping_method.*' => __('Listeden bir kargo seçin.'),
            'pickup_point.*' => __('Listeden bir teslimat noktası seçin.'),
            'pickup_store.*' => __('Listeden bir mağaza seçin.'),
            'gift_message.*' => __('Not en fazla :max karakter olabilir.', ['max' => (int) config('shop.gift_wrap.note_chars', 200)]),
            'delivery_date.*' => __('Listeden ya da takvimden bir gün seçin.'),
            'gift_receipt_email.*' => __('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com'),
            'payment_method.required' => __('Bir ödeme yöntemi seçin.'),
            'payment_method.'.Enum::class => __('Bir ödeme yöntemi seçin.'),
            'installments.*' => __('Listeden bir taksit seçeneği seçin.'),
            'accept_terms.*' => __('Devam etmek için sözleşmeleri onaylayın.'),
        ];
    }

    /**
     * The parcel can go to the province (a shop collection goes to none, a
     * cart of gift cards sends nothing).
     *
     * @param  Closure(mixed): mixed  $city
     */
    private function openCity(Closure $city): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($city): void {
            if ($this->input('shipping_method') === StorePickup::METHOD || ! DeliveryPlan::isClosed($city($value))) {
                return;
            }

            if (app(CartService::class)->lines()->every(fn (CartLine $line): bool => ! $line->isPhysical())) {
                return;
            }

            $fail(StorePickup::options() !== []
                ? __('Bu ile şu an teslimat yapamıyoruz. Başka bir adres ya da mağazadan teslimi seçin.')
                : __('Bu ile şu an teslimat yapamıyoruz. Başka bir adres seçin.'));
        };
    }

    /** The member's saved address chosen (their own), or null for a new one. */
    public function savedAddressId(): ?int
    {
        $value = (string) $this->input('shipping_address_id', '');
        $user = $this->user();

        if ($user === null || $value === '' || $value === 'new' || ! ctype_digit($value)) {
            return null;
        }

        return Address::query()->where('user_id', $user->getKey())->whereKey((int) $value)->exists() ? (int) $value : null;
    }

    /** The form as the order wants it: snapshots, E.164 phone, the payment. */
    public function checkoutData(): CheckoutData
    {
        $user = $this->user();
        $saved = $this->savedAddressId();
        $savedAddress = $saved !== null ? Address::query()->with(['city', 'district', 'place'])->find($saved) : null;
        $corporate = $this->validated('billing_type') === BillingType::Corporate->value;

        if ($savedAddress !== null) {
            $shippingAddress = $savedAddress;
            $phone = (string) $savedAddress->phone;
            $country = (string) ($savedAddress->phone_country ?: 'TR');
        } else {
            $shippingAddress = $this->address('shipping');
            $country = (string) ($user !== null ? $this->validated('shipping.phone_country') : $this->validated('phone_country'));
            $phone = (new PhoneNumber((string) ($user !== null ? $this->validated('shipping.phone') : $this->validated('phone')), $country))->formatE164();
            $shippingAddress->forceFill(['phone' => $phone, 'phone_country' => $country]);
        }

        $sameAsShipping = $this->boolean('billing_same_as_shipping');
        $billingAddress = $sameAsShipping ? $shippingAddress->replicate() : $this->address('billing');
        $billingAddress->setRelations($sameAsShipping ? $shippingAddress->getRelations() : $billingAddress->getRelations());
        $billingAddress->forceFill([
            'billing_type' => $corporate ? BillingType::Corporate : BillingType::Individual,
            'national_id' => $corporate ? null : $this->validated('billing.national_id'),
            'company' => $corporate ? trim((string) $this->validated('billing.company_name')) : null,
            'tax_office' => $corporate ? trim((string) $this->validated('billing.tax_office')) : null,
            'tax_number' => $corporate ? $this->validated('billing.tax_number') : null,
            'e_invoice' => $corporate && $this->boolean('billing.e_invoice'),
        ]);

        $keep = $savedAddress === null && ($user === null || $this->boolean('save_address'));
        $plan = new DeliveryPlan;
        $method = $this->validated('shipping_method');
        $day = $this->validated('delivery_day');
        $date = $this->boolean('gift_wrap') && $method !== StorePickup::METHOD ? $plan->chosenDate($day, $this->validated('delivery_date'), $method === DeliveryPlan::PICKUP ? null : $method) : null;

        return new CheckoutData(
            email: $user !== null ? (string) $user->email : mb_strtolower((string) $this->validated('email')),
            marketing: $this->boolean('marketing_consent'),
            phone: $phone,
            phoneCountry: $country,
            shipping: $shippingAddress->toSnapshot(),
            billing: $billingAddress->toInvoiceSnapshot(),
            newAddress: $keep ? $this->row($shippingAddress, $sameAsShipping ? $billingAddress : null) : null,
            shippingMethod: $method,
            pickupPoint: $method === StorePickup::METHOD ? $this->validated('pickup_store') : $this->validated('pickup_point'),
            giftWrap: $this->boolean('gift_wrap'),
            giftMessage: filled($this->validated('gift_message')) ? trim((string) $this->validated('gift_message')) : null,
            deliveryDate: $date instanceof CarbonImmutable ? $date : null,
            giftReceiptEmail: $this->validated('gift_receipt_email'),
            paymentMethod: PaymentMethod::from((string) $this->validated('payment_method')),
            installments: max(1, (int) $this->validated('installments', 1)),
            savedCardId: ctype_digit((string) $this->validated('saved_card_id')) ? (int) $this->validated('saved_card_id') : null,
            paymentToken: $this->validated('payment_token'),
            saveCard: $this->boolean('save_card'),
            usePoints: $user !== null ? $this->boolean('use_points') : null,
            express: $this->validated('express'),
            newBillingAddress: $keep && ! $sameAsShipping
                ? ['title' => __('Fatura Adresi'), 'phone' => $phone, 'phone_country' => $country] + $this->row($billingAddress, $billingAddress)
                : null,
            nationalId: $billingAddress->national_id,
        );
    }

    /**
     * An address of the form as an addresses row, with the company the
     * invoice goes to. The T.C. kimlik no. stays with the order: the account
     * keeps it only when the customer writes it in the address book.
     *
     * @return array<string, mixed>
     */
    private function row(Address $address, ?Address $invoice): array
    {
        return Arr::only($address->getAttributes(), [
            'title', 'first_name', 'last_name', 'phone', 'phone_country', 'city_id', 'district_id', 'place_id', 'line', 'postal_code',
        ]) + [
            'billing_type' => $invoice?->billing_type ?? BillingType::Individual,
            'company' => $invoice?->company,
            'tax_office' => $invoice?->tax_office,
            'tax_number' => $invoice?->tax_number,
            'e_invoice' => (bool) $invoice?->e_invoice,
        ];
    }

    /** An unsaved address from a group of the form (shipping[...] or billing[...]). */
    private function address(string $group): Address
    {
        $place = Place::query()->find((int) $this->validated("{$group}.neighborhood_id"));
        $address = new Address;
        $address->forceFill([
            'title' => null,
            'first_name' => trim((string) $this->validated("{$group}.first_name")),
            'last_name' => trim((string) $this->validated("{$group}.last_name")),
            'phone' => null,
            'phone_country' => null,
            'city_id' => (int) $this->validated("{$group}.city_id"),
            'district_id' => (int) $this->validated("{$group}.district_id"),
            'place_id' => $place?->getKey(),
            'line' => trim((string) $this->validated("{$group}.address_line")),
            'postal_code' => $place?->postal_code,
            'delivery_note' => null,
            'billing_type' => BillingType::Individual,
            'national_id' => null,
            'company' => null,
            'tax_office' => null,
            'tax_number' => null,
            'e_invoice' => false,
        ]);
        $address->setRelation('city', City::query()->find($address->city_id));
        $address->setRelation('district', District::query()->find($address->district_id));
        $address->setRelation('place', $place);
        $address->forceFill(['title' => $address->district?->name]);

        return $address;
    }
}
