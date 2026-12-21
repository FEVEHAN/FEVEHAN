<?php

namespace App\Mail\Support;

use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\DataExports;
use App\Models\DataExport;
use App\Models\GiftCard;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/**
 * The signed links the e-mails carry (docs/20-architecture/40-urls-and-i18n.md,
 * rule 10): the address stays fixed and readable, the token and the
 * signature ride in the query, every link in the mail's language. Each
 * link is built by the code that checks it, so the two never drift:
 *
 * | Route              | Built by                                | Query                         | Valid for                        |
 * |--------------------|-----------------------------------------|-------------------------------|----------------------------------|
 * | review-write       | here (ReviewWriteController checks)     | {order}; rating unsigned      | 60 days                          |
 * | activate-account   | AuthLinks::activateAccount              | t = id.hash                   | 7 days, until a password is set  |
 * | email-verified     | AuthLinks::verifyEmail                  | t = id.sha1(email)            | 24 hours                         |
 * | reset-password     | AuthLinks::resetPassword                | t = broker token, email       | auth.passwords.users.expire min. |
 * | newsletter-confirm | NewsletterSubscriber::confirmUrl        | t = subscriber token          | 7 days                           |
 * | unsubscribe        | NewsletterSubscriber::preferencesUrl    | t = encrypted address         | no expiry (one-click opt-out)    |
 * | gift-card-view     | GiftCard::viewUrl                       | t = gift card token           | no expiry                        |
 * | order-pay          | here / OrderStatusTransitions           | {order}                       | the payment deadline             |
 * | data-export        | AuthLinks::dataExport                   | t = export token              | 7 days, signed in                |
 */
final class SignedLinks
{
    /** Days a review link works after the e-mail (review-reminder comes 7 days later). */
    public const REVIEW_DAYS = 60;

    public const ACTIVATION_DAYS = AuthLinks::ACTIVATE_DAYS;

    public const VERIFICATION_HOURS = AuthLinks::VERIFY_HOURS;

    public const NEWSLETTER_DAYS = NewsletterSubscriber::CONFIRM_DAYS;

    public const DATA_EXPORT_DAYS = DataExport::DOWNLOAD_DAYS;

    /**
     * The review form of an order, without sign-in; a score button opens
     * it with that score chosen (?rating= rides outside the signature:
     * ReviewWriteController::UNSIGNED_QUERY).
     */
    public static function review(Order $order, ?int $rating = null): string
    {
        $url = URL::temporarySignedRoute('review-write', now()->addDays(self::REVIEW_DAYS), ['order' => $order]);

        return $rating !== null ? $url.'&rating='.$rating : $url;
    }

    /** Set the first password of an account opened with an order (decision 0106). */
    public static function activateAccount(User $user): string
    {
        return AuthLinks::activateAccount($user);
    }

    /** Verify the address; the link dies when the address changes. */
    public static function verifyEmail(User $user): string
    {
        return AuthLinks::verifyEmail($user);
    }

    public static function resetPassword(User $user, string $token): string
    {
        return AuthLinks::resetPassword($user, $token);
    }

    /** Minutes a password reset link works (config/auth.php). */
    public static function resetMinutes(): int
    {
        return AuthLinks::resetMinutes();
    }

    public static function confirmNewsletter(NewsletterSubscriber $subscriber): string
    {
        return $subscriber->confirmUrl();
    }

    /**
     * The e-mail preferences page of a commercial message: the footer link
     * and the List-Unsubscribe header (one click, RFC 8058: the page also
     * takes a POST to the same address). It never expires: consent can be
     * taken back from any old e-mail (İYS).
     */
    public static function unsubscribe(string $email): string
    {
        return NewsletterSubscriber::preferencesUrl($email, app()->getLocale());
    }

    public static function giftCard(GiftCard $giftCard): string
    {
        return $giftCard->viewUrl(app()->getLocale());
    }

    /** The payment page of an unpaid order (payment-incomplete; payment-link gets its link with the event). */
    public static function payOrder(Order $order, CarbonInterface $until): string
    {
        return URL::temporarySignedRoute('order-pay', $until, ['order' => $order]);
    }

    /** The download of the account's latest ready data copy (data-export-ready). */
    public static function dataExport(User $user): string
    {
        $export = DataExports::latestReady($user);

        return $export instanceof DataExport ? AuthLinks::dataExport($export) : route('data-export');
    }
}
