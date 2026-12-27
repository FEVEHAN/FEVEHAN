<?php

namespace App\Mail;

use App\Domain\Orders\OrderStatusTransitions;
use App\Mail\Support\SignedLinks;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * One e-mail of the shop (docs/10-design-system/75-emails.md). The class
 * name is the template's: OrderConfirmation → order-confirmation, whose
 * approved output is design-system/emails/order-confirmation.html.
 *
 * - Views: resources/views/mail/<template>.blade.php (HTML, layout
 *   mail.layouts.email) and mail/text/<template>.blade.php (the same
 *   content as text).
 * - Recipient and language come from the record: the Mailable addresses
 *   itself (envelope to) and sets its locale in the constructor, so a
 *   listener sends it with Mail::send(new OrderConfirmation($order)); a
 *   Mail::to(…) with the same address adds no second recipient.
 * - Queued after the database transaction commits.
 * - Commercial messages (isMarketing(): İYS consent required) carry the
 *   consent line and the opt-out link in the footer and the List-Unsubscribe
 *   and List-Unsubscribe-Post headers (one click, RFC 8058).
 */
abstract class ShopMailable extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    /** The subject line (75-emails.md › Liste): never an emoji, never a login code. */
    abstract public function subjectLine(): string;

    /** The inbox preview text after the subject. */
    abstract public function preheader(): string;

    /**
     * Who gets it.
     *
     * @return array<int, Address>
     */
    abstract protected function recipients(): array;

    /**
     * The view's data besides the public properties.
     *
     * @return array<string, mixed>
     */
    protected function data(): array
    {
        return [];
    }

    /** The template name: order-confirmation. */
    public static function template(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    /** A commercial message: sent only with marketing e-mail consent (İYS). */
    public function isMarketing(): bool
    {
        return false;
    }

    /** An e-mail to the shop team: no KVKK line, the team footer. */
    public function isForTeam(): bool
    {
        return false;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            to: $this->recipients(),
            subject: $this->subjectLine(),
            tags: [static::template()],
            metadata: ['template' => static::template()],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.'.static::template(),
            text: 'mail.text.'.static::template(),
            with: [
                'mailTemplate' => static::template(),
                'subject' => $this->subjectLine(),
                'preheader' => $this->preheader(),
                'marketing' => $this->isMarketing(),
                'team' => $this->isForTeam(),
                'unsubscribeUrl' => $this->isMarketing() ? $this->unsubscribeUrl() : null,
            ] + $this->data(),
        );
    }

    public function headers(): Headers
    {
        if (! $this->isMarketing()) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>, <mailto:'.config('shop.company.email').'?subject=unsubscribe>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    /**
     * A language that was switched off since the record was written (Ayarlar ›
     * Diller) has no pages: its links would answer 404. The e-mail then
     * leaves in Turkish, as the site itself now speaks to that customer.
     */
    public function send($mailer)
    {
        if (is_string($this->locale) && ! Locales::isActive($this->locale)) {
            $this->locale = Locales::DEFAULT;
        }

        return parent::send($mailer);
    }

    /** The plain-text part as it is sent (mail preview, tests). */
    public function renderText(): string
    {
        return $this->withLocale($this->locale, function (): string {
            $this->prepareMailableForDelivery();

            return (string) Container::getInstance()->make('mailer')->render($this->textView, $this->buildViewData());
        });
    }

    /** The signed opt-out page of the first recipient. */
    public function unsubscribeUrl(): string
    {
        return SignedLinks::unsubscribe($this->recipients()[0]->address);
    }

    /** "Elif Demir <elif.demir@fevehan.com>" without an empty name. */
    protected static function address(string $email, ?string $name = null): Address
    {
        return new Address($email, filled($name) ? $name : null);
    }

    /** The person who ordered: the order's address and the billing name (a gift ships to someone else). */
    protected static function orderRecipient(Order $order): Address
    {
        $billing = $order->billing_address ?? [];
        $name = trim(($billing['first_name'] ?? '').' '.($billing['last_name'] ?? ''));

        return static::address($order->email, $name !== '' ? $name : $order->customer_name);
    }

    /** Whom a return's e-mails go to: the gift's recipient when it came from a gift receipt, else the person who ordered. */
    protected static function returnRecipient(ReturnRequest $returnRequest): Address
    {
        return $returnRequest->isFromGiftReceipt()
            ? static::address((string) $returnRequest->contact_email, $returnRequest->contact_name)
            : static::orderRecipient($returnRequest->order);
    }

    /** A customer account's address. */
    protected static function userRecipient(User $user): Address
    {
        return static::address($user->email, $user->full_name);
    }

    /** "Elif": whom the order's e-mails greet (billing name, then delivery name, then the account). */
    protected static function orderFirstName(Order $order): string
    {
        return (string) ($order->billing_address['first_name']
            ?? $order->shipping_address['first_name']
            ?? $order->user?->first_name
            ?? '');
    }

    /** How the order was paid: "Visa •••• 4242 · Tek Çekim", "Havale / EFT", "Kapıda Ödeme". */
    protected static function paymentText(Order $order): string
    {
        $card = $order->cardPayment();

        if ($card === null) {
            return $order->payment_method?->label() ?? '';
        }

        return $card->card_label.' · '.($card->installments > 1
            ? __(':count Taksit', ['count' => $card->installments])
            : __('Tek Çekim'));
    }

    /** Why the order was cancelled or changed, as it was written; null for a bare label ("Mağaza İptali"), which tells the customer nothing. */
    protected static function reasonText(?string $note): ?string
    {
        $note = trim((string) $note);
        $bare = array_map(fn (string $label): string => __($label), OrderStatusTransitions::CANCEL_REASONS);

        return $note === '' || in_array($note, [...OrderStatusTransitions::CANCEL_REASONS, ...$bare], true) ? null : __($note);
    }

    /** The points the order was paid with come back; null when there are none. */
    protected static function pointsBackText(Order $order, int $points): ?string
    {
        return $points > 0 && $order->user_id !== null
            ? trans_choice('{1} Siparişte kullandığınız :count puan hesabınıza geri döndü.|[0,*] Siparişte kullandığınız :count puan hesabınıza geri döndü.', $points, ['count' => number_text($points)])
            : null;
    }
}
