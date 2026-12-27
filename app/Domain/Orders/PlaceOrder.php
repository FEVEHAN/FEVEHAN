<?php

namespace App\Domain\Orders;

use App\Domain\Cart\CartException;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Loyalty\LoyaltyException;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Payments\BankTransfer;
use App\Domain\Payments\Installments;
use App\Domain\Payments\PaymentManager;
use App\Domain\Product\GiftCardOptions;
use App\Domain\Tickets\Tickets;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\StockDepleted;
use App\Models\Address;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Places the order from the cart (docs/30-operations/30-payments-shipping.md,
 * 50-loyalty.md; decision 0106). In one transaction:
 *
 * - the stock of each line is taken (a conditional decrement: two buyers
 *   of the last unit cannot both have it);
 * - the coupon use is counted (usage limit checked again), the gift card
 *   is charged, the points are reserved (kupon → puan → hediye kartı →
 *   ödeme yöntemi);
 * - the order keeps the totals, the address snapshots and each line as it
 *   was sold (name, size, unit price);
 * - a guest's order is tied to the account of its e-mail, opened now
 *   without a password when there is none (AccountCreatedFromOrder goes out
 *   with the order confirmation).
 *
 * The order starts pending_payment. A card order waits for the bank
 * (App\Domain\Payments\CardPayment); transfer and cash on delivery are
 * confirmed by ConfirmOrder::placed() right after.
 */
class PlaceOrder
{
    public function __construct(
        private CartService $cart,
        private LoyaltyService $loyalty,
    ) {}

    /**
     * @throws OrderException
     */
    public function handle(CheckoutData $data, ?User $signedIn): Order
    {
        $this->applyChoices($data, $signedIn);

        $lines = $this->cart->lines();
        $cart = $this->cart->cart();

        if ($lines->isEmpty() || $cart === null) {
            throw OrderException::emptyCart();
        }

        $totals = $this->cart->totals();
        $physical = $lines->contains(fn (CartLine $line): bool => $line->isPhysical());
        $method = $physical ? ($data->shippingMethod ?? (string) array_key_first((array) config('payments.carriers'))) : null;
        $carrier = $method === DeliveryPlan::PICKUP ? (string) config('payments.pickup.carrier', 'yurtici') : $method;
        $shipping = $physical && $method !== StorePickup::METHOD ? $totals->shipping + DeliveryPlan::surcharge($method) : 0;

        $goods = $totals->subtotal - $totals->discount + $totals->giftWrap - $totals->pointsValue;
        $balance = $totals->giftCardCode !== null ? $totals->giftCardBalance : 0;
        $cardOnGoods = min($balance, max(0, $goods));
        $cardOnShipping = min($balance - $cardOnGoods, $shipping);
        $net = max(0, $goods - $cardOnGoods);

        $installments = $data->paymentMethod === PaymentMethod::Card ? max(1, $data->installments) : 1;

        $this->assertSubscriptionsCanRecur($lines, $data->paymentMethod, $net);

        if ($data->paymentMethod === PaymentMethod::Card && ! Installments::allows($net, $installments, Installments::cap($lines->pluck('productId')))) {
            throw OrderException::installmentsClosed();
        }

        $transfer = $data->paymentMethod === PaymentMethod::BankTransfer ? BankTransfer::discount($net) : 0;
        $interest = $data->paymentMethod === PaymentMethod::Card ? Installments::interest($net, $installments) : 0;
        $cod = $data->paymentMethod === PaymentMethod::CashOnDelivery ? (int) config('shop.cod_fee') : 0;
        $grand = $goods + $shipping + $interest - $transfer + $cod;

        if ($data->paymentMethod === PaymentMethod::CashOnDelivery && ($method === StorePickup::METHOD || ! self::allowsCashOnDelivery($lines, $grand))) {
            throw OrderException::cashOnDeliveryClosed();
        }

        $plan = new DeliveryPlan(cityId: isset($data->shipping['city_id']) ? (int) $data->shipping['city_id'] : null);
        [$from, $to] = $carrier !== null ? $plan->window($method ?? $carrier) : [null, null];
        $deliveryDate = $physical ? $plan->chosenDate($data->deliveryDate?->toDateString() ?? null, null, $carrier ?? null) : null;

        $shares = $this->cart->discountShares();

        $order = DB::transaction(function () use ($data, $signedIn, $lines, $shares, $cart, $totals, $method, $carrier, $shipping, $cardOnGoods, $cardOnShipping, $transfer, $interest, $cod, $grand, $from, $to, $deliveryDate, $physical): Order {
            [$user, $created] = $signedIn !== null ? [$signedIn, false] : $this->accountFor($data);

            $this->takeStock($lines);

            $vat = (int) config('shop.vat_rate', 20);
            $order = new Order;
            $order->forceFill([
                'user_id' => $user->getKey(),
                'account_created' => $created,
                'status' => OrderStatus::PendingPayment,
                'payment_method' => $data->paymentMethod,
                'payment_status' => PaymentStatus::Pending,
                'subtotal' => $totals->subtotal,
                'discount_total' => $totals->discount,
                'shipping_total' => $shipping,
                'cod_fee' => $cod,
                'installment_fee' => $interest,
                'gift_wrap_total' => $totals->giftWrap,
                'transfer_discount' => $transfer,
                'points_used' => $totals->pointsUsed,
                'points_value' => $totals->pointsValue,
                'gift_card_total' => $cardOnGoods + $cardOnShipping,
                'tax_total' => $grand - intdiv($grand * 100, 100 + $vat),
                'grand_total' => $grand,
                'email' => $data->email,
                'phone' => $data->phone,
                'locale' => app()->getLocale(),
                'shipping_address' => $data->shipping,
                'billing_address' => $data->billing,
                'national_id' => $data->nationalId,
                'coupon_code' => $totals->code,
                'gift_wrap' => $physical && ($totals->hasGiftWrap || $data->giftWrap),
                'gift_message' => $physical && $data->giftWrap ? $data->giftMessage : null,
                'gift_receipt' => $physical && ($data->giftReceiptEmail !== null || (bool) $cart->gift_receipt),
                'gift_receipt_email' => $physical ? $data->giftReceiptEmail : null,
                'carrier' => $carrier,
                'shipping_method' => $method,
                'pickup_point' => in_array($method, [DeliveryPlan::PICKUP, StorePickup::METHOD], true) ? $data->pickupPoint : null,
                'delivery_date' => $deliveryDate?->toDateString(),
                'points_rate' => $this->loyalty->rate($user),
                'placed_at' => now(),
                'estimated_delivery_from' => $deliveryDate?->toDateString() ?? $from?->toDateString(),
                'estimated_delivery_to' => $deliveryDate?->toDateString() ?? $to?->toDateString(),
                'transfer_due_at' => $data->paymentMethod === PaymentMethod::BankTransfer ? BankTransfer::dueAt(now()) : null,
            ])->save();

            foreach ($lines as $line) {
                $this->addItem($order, $line, $shares[$line->id] ?? 0);
            }

            $this->redeemCoupon($order, $totals->code, $totals->discount, $user);
            $this->chargeGiftCard($order, $totals->giftCardCode, $cardOnGoods + $cardOnShipping);

            if ($totals->pointsUsed > 0) {
                try {
                    $this->loyalty->spend($user, $totals->pointsUsed, $order);
                } catch (LoyaltyException $exception) {
                    throw new OrderException($exception->getMessage(), 'use_points');
                }
            }

            if ($data->newAddress !== null) {
                $this->keepAddresses($user, $data);
            }

            if ($data->marketing && ! $user->marketing_email) {
                $user->forceFill(['marketing_email' => true, 'marketing_sms' => true, 'marketing_consented_at' => now()])->save();
            }

            return $order;
        });

        return $order->setRelation('items', $order->items()->with(['product', 'variant'])->get());
    }

    /**
     * Cash on delivery: a parcel to hand over, no personalised product, and
     * a total within shop.cod_limit.
     *
     * @param  iterable<CartLine>  $lines
     */
    public static function allowsCashOnDelivery(iterable $lines, int $total): bool
    {
        $physical = false;

        foreach ($lines as $line) {
            if ($line->isPersonalized) {
                return false;
            }

            $physical = $physical || $line->isPhysical();
        }

        return $physical && $total <= (int) config('shop.cod_limit');
    }

    /**
     * A subscription line is billed again by the saved card: it needs a card
     * payment that really charges a card, at a provider that keeps cards.
     *
     * @param  iterable<CartLine>  $lines
     *
     * @throws OrderException
     */
    private function assertSubscriptionsCanRecur(iterable $lines, PaymentMethod $method, int $net): void
    {
        $subscribes = false;

        foreach ($lines as $line) {
            $subscribes = $subscribes || $line->subscriptionInterval !== null;
        }

        if (! $subscribes) {
            return;
        }

        if ($method !== PaymentMethod::Card || $net <= 0) {
            throw OrderException::subscriptionNeedsCard();
        }

        if (! app(PaymentManager::class)->gateway()->supportsSavedCards()) {
            throw OrderException::subscriptionClosed();
        }
    }

    /** The points switch and the gift block of the form go to the cart first, so the totals are the ones shown. */
    private function applyChoices(CheckoutData $data, ?User $signedIn): void
    {
        if ($signedIn !== null && $data->usePoints !== null) {
            try {
                $this->cart->usePoints($data->usePoints);
            } catch (CartException $exception) {
                throw new OrderException($exception->getMessage(), 'use_points');
            }
        }

        $cart = $this->cart->cart();

        if ($cart !== null) {
            $this->cart->setGift($data->giftWrap, $data->giftMessage, $data->giftReceiptEmail !== null || (bool) $cart->gift_receipt);
        }
    }

    /**
     * The account of the order's e-mail; opened now, without a password,
     * when there is none (decision 0106).
     *
     * @return array{0: User, 1: bool}
     */
    private function accountFor(CheckoutData $data): array
    {
        $user = User::query()->whereRaw('lower(email) = ?', [Str::lower($data->email)])->first();

        if ($user !== null) {
            return [$user, false];
        }

        $user = new User;
        $user->forceFill([
            'first_name' => (string) ($data->shipping['first_name'] ?? ''),
            'last_name' => (string) ($data->shipping['last_name'] ?? ''),
            'email' => Str::lower($data->email),
            'phone' => $data->phone,
            'phone_country' => $data->phoneCountry,
            'password' => null,
            'locale' => app()->getLocale(),
            'marketing_email' => $data->marketing,
            'marketing_sms' => $data->marketing,
            'marketing_phone' => false,
            'marketing_consented_at' => $data->marketing ? now() : null,
        ])->save();

        $this->loyalty->account($user);

        return [$user, true];
    }

    /**
     * @param  iterable<CartLine>  $lines
     *
     * @throws OrderException
     */
    private function takeStock(iterable $lines): void
    {
        $wanted = [];

        foreach ($lines as $line) {
            if ($line->stock !== null) {
                $wanted[$line->variantId] = ($wanted[$line->variantId] ?? 0) + $line->quantity;
            }
        }

        foreach ($wanted as $variantId => $quantity) {
            $taken = ProductVariant::query()
                ->whereKey($variantId)
                ->whereNotNull('stock')
                ->where('stock', '>=', $quantity)
                ->decrement('stock', $quantity);

            if ($taken === 0) {
                $variant = ProductVariant::query()->with('product')->find($variantId);

                throw OrderException::soldOut((string) ($variant?->product?->name ?? ''), max(0, (int) ($variant?->stock ?? 0)));
            }

            $variant = ProductVariant::query()->find($variantId);

            if ($variant !== null && (int) $variant->stock <= 0) {
                DB::afterCommit(fn () => StockDepleted::dispatch($variant));
            }
        }
    }

    /** @param  int  $discount  the line's own share of the coupon (CartService::discountShares) */
    private function addItem(Order $order, CartLine $line, int $discount = 0): OrderItem
    {
        $variant = $line->variant;
        $names = $line->product?->getTranslations('name') ?: [app()->getLocale() => $line->name];
        $variantNames = [];

        foreach (Locales::known() as $locale) {
            $variantNames[$locale] = Locales::in($locale, fn (): string => match (true) {
                $line->isGiftCard => money((int) ($line->options['gift_card']['amount'] ?? $line->unitPrice), false),
                $variant !== null => (string) $variant->label,
                default => $line->variantLabel,
            });
        }

        $item = new OrderItem;
        $item->forceFill([
            'order_id' => $order->getKey(),
            'product_id' => $line->productId,
            'product_variant_id' => $line->variantId,
            'name' => $names,
            'variant_name' => array_filter($variantNames, fn (string $name): bool => $name !== '') ?: null,
            'sku' => $variant?->sku,
            'unit_price' => $line->unitPrice,
            'compare_at_price' => $line->compareAtPrice,
            'quantity' => $line->quantity,
            'line_total' => $line->total(),
            'discount_total' => $discount,
            'options' => $line->options === [] ? null : $line->options,
            'returned_quantity' => 0,
        ])->save();

        if ($line->isGiftCard) {
            $this->prepareGiftCards($order, $item, $line);
        }

        if ($line->isTicket) {
            app(Tickets::class)->prepare($item->setRelation('order', $order));
        }

        return $item;
    }

    /**
     * A gift card bought: one card per unit, kept closed until the order
     * is paid (IssueGiftCards opens them; the delivery scan sends them).
     */
    private function prepareGiftCards(Order $order, OrderItem $item, CartLine $line): void
    {
        $sender = trim(($order->shipping_address['first_name'] ?? '').' '.($order->shipping_address['last_name'] ?? ''));
        $options = (array) ($line->options['gift_card'] ?? []);
        $amount = (int) ($options['amount'] ?? $line->unitPrice);
        $sendAt = filled($options['send_date'] ?? null) ? GiftCardOptions::sendAt((string) $options['send_date']) : null;
        /* “Kendime Gönder”: no recipient was asked for, the card goes to the buyer and into the buyer's account. */
        $toBuyer = blank($options['recipient_email'] ?? null);

        for ($i = 0; $i < $line->quantity; $i++) {
            GiftCard::query()->create([
                'initial_amount' => $amount,
                'balance' => $amount,
                'expires_at' => now()->addYears((int) config('shop.gift_card.years', 2))->toDateString(),
                'user_id' => $toBuyer ? $order->user_id : null,
                'recipient_name' => $options['recipient_name'] ?? ($toBuyer && $sender !== '' ? $sender : null),
                'recipient_email' => $toBuyer ? $order->email : $options['recipient_email'],
                'recipient_phone' => $toBuyer ? null : ($options['recipient_phone'] ?? null),
                'sender_name' => $sender !== '' ? $sender : null,
                'message' => $options['message'] ?? null,
                'deliver_at' => $sendAt,
                'order_item_id' => $item->getKey(),
                'is_active' => false,
            ]);
        }
    }

    /** @throws OrderException */
    private function redeemCoupon(Order $order, ?string $code, int $discount, User $user): void
    {
        if ($code === null) {
            return;
        }

        $coupon = Coupon::query()->where('code', $code)->first();

        if ($coupon === null) {
            return;
        }

        if ($coupon->usesPerMember() !== null
            && CouponRedemption::query()->where('coupon_id', $coupon->getKey())->where('user_id', $user->getKey())->whereNull('reverted_at')->count() >= $coupon->usesPerMember()) {
            throw OrderException::codeUsedUp();
        }

        $counted = Coupon::query()
            ->whereKey($coupon->getKey())
            ->where(fn ($query) => $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->increment('used_count');

        if ($counted === 0) {
            throw OrderException::codeUsedUp();
        }

        CouponRedemption::query()->create([
            'coupon_id' => $coupon->getKey(),
            'order_id' => $order->getKey(),
            'user_id' => $user->getKey(),
            'amount' => $discount,
        ]);
    }

    /** @throws OrderException */
    private function chargeGiftCard(Order $order, ?string $code, int $amount): void
    {
        if ($code === null || $amount <= 0) {
            return;
        }

        $card = GiftCard::query()->where('code', $code)->first();
        $charged = $card === null ? 0 : GiftCard::query()
            ->whereKey($card->getKey())
            ->where('is_active', true)
            ->where('balance', '>=', $amount)
            ->decrement('balance', $amount);

        if ($charged === 0) {
            throw OrderException::giftCardBalance();
        }

        GiftCardTransaction::query()->create([
            'gift_card_id' => $card->getKey(),
            'order_id' => $order->getKey(),
            'amount' => -$amount,
            'balance_after' => (int) $card->balance - $amount,
            'note' => Locales::each(fn (string $locale): string => __(':number siparişinde kullanıldı', ['number' => $order->number], $locale)),
        ]);
    }

    /**
     * A new delivery address goes into the account: always with a guest's
     * order, on request for a member. The account's first address becomes
     * its default for deliveries and invoices; a different invoice address
     * typed with it (the company, its tax details) is kept too, as the one
     * for invoices, so the next order finds it filled in. An account that
     * already has addresses keeps its own invoice address.
     */
    private function keepAddresses(User $user, CheckoutData $data): void
    {
        $first = ! $user->addresses()->exists();
        $delivery = $this->keepAddress($user, (array) $data->newAddress);

        if (! $first) {
            return;
        }

        $invoice = $data->newBillingAddress !== null ? $this->keepAddress($user, $data->newBillingAddress) : $delivery;
        $delivery->forceFill(['is_default' => true])->save();
        $invoice->forceFill(['is_billing_default' => true])->save();
    }

    /** @param  array<string, mixed>  $address */
    private function keepAddress(User $user, array $address): Address
    {
        return $user->addresses()->sameAs($address)->first() ?? $user->addresses()->create($address);
    }
}
