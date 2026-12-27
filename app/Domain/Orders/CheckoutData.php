<?php

namespace App\Domain\Orders;

use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;

/**
 * The checkout form, checked (App\Http\Requests\Checkout\CheckoutRequest):
 * the contact, the address snapshots the order keeps, the shipping and
 * gift choices and the payment. The phone is E.164. usePoints null: the
 * form did not offer points (a guest), the cart's choice stands.
 */
final readonly class CheckoutData
{
    /**
     * @param  array<string, mixed>  $shipping  orders.shipping_address
     * @param  array<string, mixed>  $billing  orders.billing_address
     * @param  array<string, mixed>|null  $newAddress  an addresses row to keep in the account
     * @param  array<string, mixed>|null  $newBillingAddress  a different invoice address typed with an address that is kept: it goes into the account when that address is the account's first
     * @param  string|null  $nationalId  orders.national_id, the T.C. kimlik no. of a personal invoice
     */
    public function __construct(
        public string $email,
        public bool $marketing,
        public string $phone,
        public string $phoneCountry,
        public array $shipping,
        public array $billing,
        public ?array $newAddress,
        public ?string $shippingMethod,
        public ?string $pickupPoint,
        public bool $giftWrap,
        public ?string $giftMessage,
        public ?CarbonImmutable $deliveryDate,
        public ?string $giftReceiptEmail,
        public PaymentMethod $paymentMethod,
        public int $installments = 1,
        public ?int $savedCardId = null,
        public ?string $paymentToken = null,
        public bool $saveCard = false,
        public ?bool $usePoints = null,
        public ?string $express = null,
        public ?array $newBillingAddress = null,
        public ?string $nationalId = null,
    ) {}
}
