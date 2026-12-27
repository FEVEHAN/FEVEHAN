<?php

namespace App\Domain\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * A card payment provider (docs/30-operations/30-payments-shipping.md:
 * the payment layer is an adapter, no shop depends on one provider).
 *
 * The card data never reaches this server (docs/20-architecture/
 * 50-security.md › PCI DSS): a gateway opens the provider's hosted form or
 * its 3D Secure page (start), and later reads the provider's answer on the
 * callback address, trusting it only after its signature, or the
 * provider's own server-to-server confirmation, checks out (complete).
 */
interface PaymentGateway
{
    /** The code kept with every payment (payments.provider) and used in the callback address. */
    public function name(): string;

    /** Whether the customer's saved cards can pay here (the provider keeps the card, the shop a token). */
    public function supportsSavedCards(): bool;

    /**
     * Whether the callback address is called by the provider's server (it
     * waits for a plain "OK") rather than by the customer's browser, which
     * the provider then sends to successUrl or failureUrl.
     */
    public function notifiesServer(): bool;

    /**
     * Opens a card payment: where the customer's browser goes next (the
     * provider's hosted form or the bank's 3D Secure page).
     *
     * @throws PaymentException when the provider refuses to open it
     */
    public function start(PaymentRequest $request): PaymentRedirect;

    /**
     * The provider's answer posted to the callback address, verified.
     *
     * @throws InvalidPaymentResponse when the answer is not the provider's (signature) or cannot be read
     */
    public function complete(Request $request): PaymentResult;

    /**
     * Charges a saved card with no customer present (a subscription's
     * delivery): the provider answers at once, there is no 3D Secure page.
     * A refusal is a result (successful: false); only a provider that cannot
     * be reached or does not do this at all throws.
     *
     * @throws PaymentException when the charge could not be tried
     */
    public function charge(PaymentRequest $request): PaymentResult;

    /**
     * Sends a part of a captured payment, or all of it, back to the card
     * (kuruş). A refusal is a result (successful: false) with what was sent
     * before it stopped; only a provider that cannot be asked at all throws.
     *
     * @throws PaymentException when the refund could not be tried
     */
    public function refund(Payment $payment, int $amount): RefundResult;

    /**
     * What the first digits of a card (6 to 8, never the whole number) say
     * about its programme and instalments; null when the provider cannot
     * tell, then every plan of the cart is offered.
     */
    public function cardProgram(string $bin): ?CardProgram;
}
