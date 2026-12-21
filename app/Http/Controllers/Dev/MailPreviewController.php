<?php

namespace App\Http\Controllers\Dev;

use App\Domain\Assistant\Assistant;
use App\Domain\Orders\StorePickup;
use App\Enums\Availability;
use App\Enums\FormType;
use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Mail;
use App\Mail\ShopMailable;
use App\Models\AssistantConversation;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\Coupon;
use App\Models\EventTicket;
use App\Models\FormSubmission;
use App\Models\GiftCard;
use App\Models\KvkkRequest;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Referral;
use App\Models\Reminder;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\StockAlert;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Every e-mail of the shop rendered with the seeded data (local only;
 * php artisan db:seed). Nothing is written: records the seed lacks (a cart,
 * a newsletter subscriber, a KVKK application…) are built in memory.
 *
 *   GET /_mail                    the list: subject, type, links
 *   GET /_mail/{template}         the HTML e-mail (?lang=en for English)
 *   GET /_mail/{template}.txt     its plain-text part
 */
class MailPreviewController extends Controller
{
    public function index(): Response
    {
        $rows = collect(self::templates())->map(function (string $class, string $template): string {
            $mail = $this->mailable($template);
            $kind = $mail->isForTeam() ? 'ekip' : ($mail->isMarketing() ? 'izinli' : 'işlem');
            $links = collect(Locales::all())->map(fn (string $locale): string => '<a href="'.e(url('_mail/'.$template).'?lang='.$locale).'">'.$locale.'</a> '
                .'<a href="'.e(url('_mail/'.$template.'.txt').'?lang='.$locale).'">txt</a>')->implode(' · ');

            return '<tr><td><code>'.e($template).'</code></td><td>'.e($mail->subjectLine()).'</td><td>'.$kind.'</td><td>'.$links.'</td></tr>';
        })->implode("\n");

        return $this->page('<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>E-postalar</title></head><body>'
            .'<h1>E-postalar ('.count(self::templates()).')</h1><table><thead><tr><th>Şablon</th><th>Konu</th><th>Tür</th><th>Ön İzleme</th></tr></thead><tbody>'
            .$rows.'</tbody></table></body></html>', 'text/html');
    }

    public function show(Request $request, string $template): Response
    {
        if (str_ends_with($template, '.txt')) {
            return $this->page($this->localized($request, Str::beforeLast($template, '.txt'))->renderText(), 'text/plain');
        }

        return $this->page($this->localized($request, $template)->render(), 'text/html');
    }

    /**
     * The e-mails by template name: order-confirmation => App\Mail\OrderConfirmation.
     *
     * @return array<string, class-string<ShopMailable>>
     */
    public static function templates(): array
    {
        return collect(glob(app_path('Mail/*.php')) ?: [])
            ->map(fn (string $path): string => 'App\\Mail\\'.basename($path, '.php'))
            ->filter(fn (string $class): bool => is_subclass_of($class, ShopMailable::class) && ! (new \ReflectionClass($class))->isAbstract())
            ->mapWithKeys(fn (string $class): array => [$class::template() => $class])
            ->sortKeys()
            ->all();
    }

    /** One e-mail with sample data from the seeded shop. */
    public function mailable(string $template): ShopMailable
    {
        $elif = fn (): User => User::query()->where('email', 'elif.demir@fevehan.com')->first() ?? User::query()->latest('id')->firstOrFail();
        $order = fn (string $number = 'ORD-2026-000318'): Order => Order::query()->with(['items.product.images', 'items.variant', 'payments', 'shipments'])->where('number', $number)->first()
            ?? Order::query()->with(['items.product.images', 'items.variant', 'payments', 'shipments'])->latest('id')->firstOrFail();
        $return = fn (): ReturnRequest => ReturnRequest::query()->where('number', 'IAD-2026-000045')->first() ?? ReturnRequest::query()->latest('id')->firstOrFail();
        $subscription = fn (): Subscription => Subscription::query()->latest('id')->firstOrFail();
        $giftCard = fn (): GiftCard => GiftCard::query()->where('code', 'HK7Q-2M9X-4PLD')->first() ?? GiftCard::query()->latest('id')->firstOrFail();
        $review = fn (): Review => Review::query()->whereNotNull('user_id')->orderByRaw('reply is null')->latest('id')->first() ?? Review::query()->latest('id')->firstOrFail();
        $coupon = fn (string $code): Coupon => Coupon::query()->where('code', $code)->first() ?? Coupon::query()->latest('id')->firstOrFail();
        $alert = fn (): StockAlert => StockAlert::query()->latest('id')->firstOrFail();

        return match ($template) {
            'order-confirmation' => new Mail\OrderConfirmation($order()),
            'transfer-instructions' => new Mail\TransferInstructions($order('ORD-2026-000301')),
            'transfer-reminder' => new Mail\TransferReminder($order('ORD-2026-000301')),
            'payment-received' => new Mail\PaymentReceived($this->unsaved($order('ORD-2026-000301'), ['status' => OrderStatus::Processing, 'payment_status' => PaymentStatus::Paid, 'paid_at' => now()])),
            'transfer-cancelled' => new Mail\TransferCancelled($this->unsaved($order('ORD-2026-000301'), ['status' => OrderStatus::Cancelled, 'cancelled_at' => now()])),
            'payment-incomplete' => new Mail\PaymentIncomplete($this->unsaved($order(), ['status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Failed])),
            'payment-link' => new Mail\PaymentLink($this->unsaved($order(), ['status' => OrderStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending]), null, now()->endOfDay()),
            'order-updated' => new Mail\OrderUpdated($order(), ['shipping_address' => [
                'from' => ['title' => 'Ev', 'lines' => ['Caferağa Mah. Moda Cad. No.: 12 D.: 4', 'Kadıköy / İstanbul']],
                'to' => ['title' => 'İş', 'lines' => ['Levent Mah. Büyükdere Cad. No.: 185', 'Levent / İstanbul']],
            ]]),
            'cancel-request-received' => new Mail\CancelRequestReceived($order('ORD-2026-000321')),
            'order-cancelled' => new Mail\OrderCancelled($this->unsaved($order('ORD-2026-000321'), ['status' => OrderStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'depodaki son ürün hasarlı çıktığı için'])),
            'invoice-ready' => new Mail\InvoiceReady($order()),
            'shipped' => new Mail\Shipped($order(), $order()->shipments->sortByDesc('id')->first()),
            'pre-order' => new Mail\PreOrder($this->preOrder()),
            'store-pickup-ready' => new Mail\StorePickupReady($this->unsaved($order(), ['shipping_method' => StorePickup::METHOD, 'pickup_point' => 'istanbul-moda-konsept-magaza', 'tracking_number' => 'K7M2Q9']), null),
            'partial-shipment' => $this->partialShipment($order()),
            'shipping-delayed' => new Mail\ShippingDelayed($order(), now()->addDays(3), now()->addDays(4)),
            'out-for-delivery' => new Mail\OutForDelivery($order(), now()->setTime(13, 0), now()->setTime(17, 0)),
            'delivery-failed' => new Mail\DeliveryFailed($order(), 'Yurtiçi Kargo Moda Şubesi', 'Moda Cad. No.: 45, Kadıköy', now()->addWeek()),
            'return-received' => new Mail\ReturnReceived($return()),
            'return-label' => new Mail\ReturnLabel($return()),
            'exchange-shipped' => new Mail\ExchangeShipped($this->unsaved($return(), ['tracking_number' => $return()->tracking_number ?? '123456789055'])),
            'return-arrived' => new Mail\ReturnArrived($return()),
            'refund' => new Mail\Refund($return()),
            'return-rejected' => new Mail\ReturnRejected($return(), 'Oda spreyinin ambalajı açılmış ve yaklaşık yarısı kullanılmış.'),
            'delivered-review' => new Mail\DeliveredReview($this->delivered($order())),
            'satisfaction-survey' => new Mail\SatisfactionSurvey($this->delivered($order())),
            'review-reminder' => new Mail\ReviewReminder($this->delivered($order())),
            'review-published' => new Mail\ReviewPublished($review()),
            'review-rejected' => new Mail\ReviewRejected($this->unsaved($review(), ['status' => ReviewStatus::Rejected, 'reject_reason' => 'Değerlendirme bir sağlık iddiası içeriyor.'])),
            'welcome' => new Mail\Welcome($elif()),
            'verify-email' => new Mail\VerifyEmail($elif()),
            'activate-account' => new Mail\ActivateAccount($elif(), $order()),
            'password-reset' => new Mail\PasswordReset($elif(), 'preview-token'),
            'login-code' => new Mail\LoginCode($elif()->email, '482913', $elif()),
            'data-export-ready' => new Mail\DataExportReady($elif(), 184 * 1024, now()->addDays(7)),
            'kvkk-request-received' => new Mail\KvkkRequestReceived($this->kvkkRequest($elif())),
            'account-deleted' => new Mail\AccountDeleted($elif()->email, (string) $elif()->first_name, (string) ($elif()->locale ?? 'tr')),
            'new-device-login' => new Mail\NewDeviceLogin($elif(), 'Safari · iPhone', 'İzmir, Türkiye', now()),
            'password-changed' => new Mail\PasswordChanged($elif(), 'Safari, iPhone', 'İstanbul'),
            'email-changed' => new Mail\EmailChanged($elif(), 'elif.eski@fevehan.com', 'Chrome, Windows'),
            'passkey-added' => new Mail\PasskeyAdded($elif(), 'iCloud Anahtar Zinciri', 'Safari · MacBook'),
            'two-factor-enabled' => new Mail\TwoFactorEnabled($elif()),
            'stock-alert-registered' => new Mail\StockAlertRegistered($alert()),
            'back-in-stock' => new Mail\BackInStock($alert()),
            'abandoned-cart' => new Mail\AbandonedCart($this->cart($elif())),
            'abandoned-cart-reminder' => new Mail\AbandonedCartReminder($this->cart($elif())),
            'browse-abandonment' => new Mail\BrowseAbandonment($elif(), $this->product('siyah-tutun')),
            'reorder-reminder' => new Mail\ReorderReminder($elif(), $order()->items->first()),
            'date-reminder' => new Mail\DateReminder($elif(), $this->dateReminder($elif()), now()->addDays(7), 7),
            'first-burn-care' => new Mail\FirstBurnCare($this->delivered($order())),
            'newsletter-confirm' => new Mail\NewsletterConfirm($this->subscriber()),
            'newsletter-welcome' => new Mail\NewsletterWelcome($this->subscriber(), $coupon('HOSGELDIN10')),
            'coupon-assigned' => new Mail\CouponAssigned($coupon('DOGUMGUNU15'), $elif()),
            'gift-card-received' => new Mail\GiftCardReceived($giftCard()),
            'event-tickets' => new Mail\EventTickets($order(), $this->sampleTickets($order())),
            'gift-card-sent' => new Mail\GiftCardSent($giftCard()),
            'gift-order-shipped' => new Mail\GiftOrderShipped($order(), 'zeynep@fevehan.com'),
            'subscription-started' => new Mail\SubscriptionStarted($subscription()),
            'subscription-upcoming' => new Mail\SubscriptionUpcoming($subscription()),
            'subscription-payment-failed' => new Mail\SubscriptionPaymentFailed($subscription(), 'Kartın süresi dolmuş'),
            'subscription-cancelled' => new Mail\SubscriptionCancelled($subscription()),
            'points-earned' => new Mail\PointsEarned($elif(), 196, $order('ORD-2026-000287')),
            'tier-upgraded' => new Mail\TierUpgraded($elif(), LoyaltyTier::Gold),
            'referral-invite' => new Mail\ReferralInvite($elif()),
            'referral-reward' => new Mail\ReferralReward((new Referral)->forceFill(['referred_name' => 'Deniz K.'])->setRelation('referrer', $elif()), (int) config('loyalty.referral')),
            'points-expiring' => new Mail\PointsExpiring($elif(), 200, now()->endOfMonth()),
            'message-received' => new Mail\MessageReceived($this->contactRequest($elif())),
            'appointment-confirmed' => new Mail\AppointmentConfirmed($this->submission($elif(), FormType::SpaceScenting), now()->addDays(4)->setTime(14, 0), 'Moda Cad. No.: 12, Kadıköy, İstanbul', 'Görüşme yaklaşık bir saat sürer; deneme kokularını biz getiririz.'),
            'event-confirmed' => new Mail\EventConfirmed($this->submission($elif(), FormType::Events), now()->addDays(59), 120, 'Etiket taslağını iki gün içinde onayınıza gönderiyoruz.'),
            'assistant-transcript' => new Mail\AssistantTranscript($this->conversation($elif()), $elif()->email),
            'corporate-quote-received' => new Mail\CorporateQuoteReceived($this->corporateQuote()),
            'low-stock-alert' => new Mail\LowStockAlert($this->lowStock(), ['info@fevehan.com']),
            default => abort(404),
        };
    }

    private function localized(Request $request, string $template): ShopMailable
    {
        abort_unless(array_key_exists($template, self::templates()), 404);

        $mail = $this->mailable($template);
        $locale = (string) $request->query('lang', '');

        if (in_array($locale, Locales::known(), true)) {
            $mail->locale($locale);
        }

        return $mail;
    }

    private function page(string $body, string $type): Response
    {
        return response($body, 200, [
            'Content-Type' => $type.'; charset=utf-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * A copy of a record with other values, never saved; its loaded
     * relations come along.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function unsaved($model, array $attributes)
    {
        $copy = clone $model;
        $copy->forceFill($attributes);

        return $copy;
    }

    private function delivered(Order $order): Order
    {
        return $order->status->wasDelivered()
            ? $order
            : $this->unsaved($order, ['status' => OrderStatus::Delivered, 'delivered_at' => now()->subDay()]);
    }

    /** An order with one product not out yet, in memory. */
    private function preOrder(): Order
    {
        $order = Order::query()->with('items.product')->latest('id')->firstOrFail();
        $item = clone $order->items->first();
        $item->setRelation('product', $this->unsaved($item->product, ['availability' => Availability::Preorder, 'available_at' => now()->addDays(25)]));

        return $order->setRelation('items', new \Illuminate\Database\Eloquent\Collection([$item]));
    }

    /** Two unsaved tickets of a sample workshop (the real ones come with a paid ticket order). */
    private function sampleTickets(Order $order): Collection
    {
        $product = $this->unsaved($order->items->first()->product, [
            'name' => 'Mum Yapım Atölyesi',
            'details' => ['event' => ['starts_at' => '2027-02-20 14:00', 'place' => 'Moda Cad. No.: 12, Kadıköy, İstanbul']],
        ]);

        return collect(['K7M2-9QX4', 'H4TD-6WPN'])->map(fn (string $code): EventTicket => (new EventTicket)->forceFill(['code' => $code, 'token' => 'ornek'])->setRelation('product', $product));
    }

    private function submission(User $user, FormType $type): FormSubmission
    {
        return (new FormSubmission)->forceFill([
            'type' => $type,
            'user_id' => $user->id,
            'name' => $user->full_name,
            'email' => $user->email,
            'locale' => 'tr',
            'data' => ['event_date' => now()->addDays(64)->toDateString(), 'quantity' => 120],
        ]);
    }

    private function partialShipment(Order $order): Mail\PartialShipment
    {
        $shipment = $order->shipments->sortByDesc('id')->first();
        abort_if($shipment === null, 404, 'The sample order has no shipment.');

        return new Mail\PartialShipment($order, $shipment, [$order->items->first()->id], now()->addDays(3));
    }

    private function product(string $slug): Product
    {
        return Product::query()->whereSlug($slug, 'tr')->first() ?? Product::query()->latest('id')->firstOrFail();
    }

    private function variant(string $slug, string $size): ProductVariant
    {
        $variants = $this->product($slug)->variants;

        return $variants->first(fn (ProductVariant $variant): bool => $variant->size_code === $size || $variant->translate('name', 'tr') === $size)
            ?? $variants->firstOrFail();
    }

    /** Elif's cart (Amber ve Sedir, Beyaz Ada Çayı), in memory. */
    private function cart(User $user): Cart
    {
        $cart = (new Cart)->forceFill(['user_id' => $user->id, 'email' => $user->email, 'locale' => $user->locale ?? 'tr']);
        $cart->setRelation('user', $user);

        $items = collect([['amber-ve-sedir', 'medium'], ['beyaz-ada-cayi', '20 çubuk']])->map(function (array $line): CartItem {
            $variant = $this->variant($line[0], $line[1]);
            $item = (new CartItem)->forceFill(['product_variant_id' => $variant->id, 'quantity' => 1, 'added_price' => $variant->price]);

            return $item->setRelation('variant', $variant);
        });

        return $cart->setRelation('items', new \Illuminate\Database\Eloquent\Collection($items->all()));
    }

    /** The design's example: a personal date, the customer's mother's birthday. */
    private function dateReminder(User $user): Reminder
    {
        return (new Reminder)->forceFill([
            'kind' => 'personal',
            'title' => 'Annemin Doğum Günü',
            'remind_on' => now()->addDays(7)->toDateString(),
            'days_before' => 7,
        ])->setRelation('user', $user);
    }

    private function subscriber(): NewsletterSubscriber
    {
        return NewsletterSubscriber::query()->latest('id')->first()
            ?? (new NewsletterSubscriber)->forceFill([
                'email' => 'zeynep@fevehan.com',
                'first_name' => 'Zeynep',
                'locale' => 'tr',
                'source' => 'footer',
                'token' => Str::random(40),
                'consented_at' => now(),
            ]);
    }

    private function kvkkRequest(User $user): KvkkRequest
    {
        return KvkkRequest::query()->latest('id')->first()
            ?? (new KvkkRequest)->forceFill([
                'number' => 'KVKK-2026-000027',
                'user_id' => $user->id,
                'name' => $user->full_name,
                'email' => $user->email,
                'relation' => 'customer',
                'requests' => ['delete'],
                'reply_by' => 'email',
                'locale' => $user->locale ?? 'tr',
                'status' => RequestStatus::Received,
                'due_at' => now()->addDays(30),
                'created_at' => now(),
            ]);
    }

    private function conversation(User $user): AssistantConversation
    {
        return AssistantConversation::query()->latest('id')->first()
            ?? (new AssistantConversation)->forceFill([
                'token' => 'onizleme',
                'user_id' => $user->getKey(),
                'locale' => app()->getLocale(),
                'created_at' => now(),
                'messages' => [
                    Assistant::welcome()->toMessage(),
                    ['who' => 'customer', 'at' => now()->subMinutes(2)->toIso8601String(), 'text' => 'Kuru Gül mum kaç saat yanar?'],
                    ['who' => 'assistant', 'at' => now()->subMinute()->toIso8601String(), 'text' => '220 g mum yaklaşık 45 saat yanar; ilk yakışta yüzeyin tamamı eriyene kadar bekleyin.'],
                ],
            ]);
    }

    private function contactRequest(User $user): ContactRequest
    {
        return ContactRequest::query()->latest('id')->first()
            ?? (new ContactRequest)->forceFill([
                'number' => 'TLP-2026-000184',
                'user_id' => $user->id,
                'name' => $user->full_name,
                'email' => $user->email,
                'topic' => 'order',
                'message' => 'Siparişime hediye notu eklemeyi unuttum, ekleyebilir misiniz?',
                'locale' => $user->locale ?? 'tr',
                'status' => RequestStatus::Received,
                'created_at' => now(),
            ]);
    }

    private function corporateQuote(): CorporateQuote
    {
        return CorporateQuote::query()->latest('id')->first()
            ?? (new CorporateQuote)->forceFill([
                'number' => 'KRM-2026-000012',
                'company' => 'Örnek Yazılım AŞ',
                'name' => 'Deniz Aydın',
                'email' => 'deniz@ornekyazilim.com',
                'quantity' => 120,
                'budget_per_person' => 150000,
                'delivery_date' => now()->addWeeks(3)->toDateString(),
                'logo_print' => true,
                'products' => ['amber-ve-sedir', 'kesif-seti'],
                'locale' => 'tr',
                'status' => RequestStatus::Received,
                'created_at' => now(),
            ]);
    }

    /** @return Collection<int, ProductVariant> */
    private function lowStock(): Collection
    {
        return ProductVariant::query()->with('product')->whereNotNull('stock')->orderBy('stock')->take(3)->get();
    }
}
