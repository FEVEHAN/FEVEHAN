<?php

namespace App\Http\Requests\Checkout;

use App\Models\Order;
use App\Models\ReturnRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Guest order tracking (pages_account.py › order_tracking): the order
 * number and the e-mail or the mobile number used in the order.
 */
class TrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'order_number' => self::number($this->input('order_number')),
            'contact' => is_scalar($contact = $this->input('contact')) ? trim((string) $contact) : '',
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'order_number' => ['required', 'string', 'max:30'],
            'contact' => ['required', 'string', 'max:254'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_number.*' => __('Sipariş numarasını yazın. Örnek: ORD-2026-000318'),
            'contact.*' => __('Siparişte kullandığınız e-posta adresini ya da telefon numarasını yazın.'),
        ];
    }

    /**
     * A number as the shop writes it: “#ord 2026 000318”, a long dash or a
     * Turkish keyboard's “İAD” all mean the same record.
     */
    public static function number(mixed $typed): string
    {
        if (! is_scalar($typed)) {
            return '';
        }

        $number = Str::upper(strtr(trim((string) $typed), ['İ' => 'I', 'ı' => 'i', '–' => '-', '—' => '-', '#' => '']));

        return preg_match('/^([A-Z]{3})[\s-]*(\d{4})[\s-]*(\d{6})$/', trim($number), $parts) === 1
            ? "{$parts[1]}-{$parts[2]}-{$parts[3]}"
            : trim($number);
    }

    /**
     * The order, or the return (IAD-…, the exchange parcel's e-mail), the
     * number and the contact point to; null when they do not match. A
     * return started from a gift receipt belongs to the gift's recipient:
     * the buyer's contact does not open it.
     */
    public function record(): Order|ReturnRequest|null
    {
        $number = (string) $this->validated('order_number');

        if (str_starts_with($number, ReturnRequest::NUMBER_PREFIX.'-')) {
            $return = ReturnRequest::query()->with('order')->where('number', $number)->first();

            return $return !== null && $this->belongsTo($return->recipientEmail(), $return->isFromGiftReceipt() ? '' : (string) $return->order?->phone)
                ? $return
                : null;
        }

        $order = Order::query()->where('number', $number)->first();

        return $order !== null && $this->belongsTo((string) $order->email, (string) $order->phone) ? $order : null;
    }

    private function belongsTo(string $email, string $phone): bool
    {
        $contact = (string) $this->validated('contact');

        return str_contains($contact, '@')
            ? $email !== '' && Str::lower($contact) === Str::lower($email)
            : $this->samePhone($contact, $phone);
    }

    private function samePhone(string $typed, string $stored): bool
    {
        if ($stored === '') {
            return false;
        }

        try {
            $country = str_starts_with(preg_replace('/[^\d+]/', '', $typed) ?? '', '+') ? null : 'TR';

            return (new PhoneNumber($typed, $country))->formatE164() === (new PhoneNumber($stored, 'TR'))->formatE164();
        } catch (Throwable) {
            return false;
        }
    }
}
