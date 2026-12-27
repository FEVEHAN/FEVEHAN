<?php

namespace App\Http\Requests\Account;

use App\Domain\Product\GiftCardOptions;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * A bought gift card that has not gone out yet (pages_account.order_detail
 * › “Gönderilmeyi Bekleyen Hediye Kartları”): who it goes to and on which
 * day, with the limits of the gift card page (a day from today to a year
 * on; empty: as soon as the payment is approved). The order and the card
 * are authorised in the controller (OrderPolicy::changeGiftCard).
 */
class GiftCardRecipientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $country = strtoupper(trim((string) $this->input('recipient_phone_country', 'TR')));

        $this->merge([
            'recipient_phone_country' => $country,
            'recipient_phone' => filled($this->input('recipient_phone')) ? AddressRequest::nationalNumber((string) $this->input('recipient_phone'), $country) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'max:80'],
            'recipient_email' => ['required', 'string', 'email', 'max:255'],
            'recipient_phone_country' => ['required', Rule::in(array_keys((array) config('shop.phone_countries', []) + (array) config('shop.phone_countries_more', [])))],
            'recipient_phone' => array_values(array_filter([
                'nullable',
                'string',
                'max:20',
                $this->input('recipient_phone_country') === 'TR' ? 'regex:/^5\d{9}$/' : null,
                (new Phone)->countryField('recipient_phone_country'),
            ])),
            'send_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.GiftCardOptions::make()->lastSendDate()->toDateString()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'recipient_name.*' => __('Alıcının adını yazın.'),
            'recipient_email.required' => __('Alıcının e-posta adresini yazın.'),
            'recipient_email.*' => __('Alıcının e-posta adresini kontrol edin.'),
            'recipient_phone.*' => __('Geçerli bir cep telefonu numarası girin.'),
            'recipient_phone.'.Phone::class => __('Geçerli bir cep telefonu numarası girin.'),
            'recipient_phone_country.*' => __('Listeden bir ülke kodu seçin.'),
            'send_date.*' => __('Gönderim tarihi bugün ile bir yıl sonrası arasında olmalı.'),
        ];
    }

    public function recipientName(): string
    {
        return trim((string) $this->validated('recipient_name'));
    }

    public function recipientEmail(): string
    {
        return Str::lower(trim((string) $this->validated('recipient_email')));
    }

    /** E.164; null: no text message goes out. */
    public function recipientPhone(): ?string
    {
        $phone = $this->validated('recipient_phone');

        return filled($phone) ? (new PhoneNumber((string) $phone, (string) $this->validated('recipient_phone_country')))->formatE164() : null;
    }

    /** The chosen day at the hour cards go out; null: as soon as the payment is approved. */
    public function sendDate(): ?CarbonImmutable
    {
        return filled($this->validated('send_date')) ? GiftCardOptions::sendAt((string) $this->validated('send_date')) : null;
    }
}
