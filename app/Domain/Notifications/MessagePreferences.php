<?php

namespace App\Domain\Notifications;

use App\Models\NewsletterSubscriber;
use App\Models\User;

/**
 * What a person wants to be written about: the switches of İletişim
 * Tercihlerim, of the favourites page and of E-posta Tercihleri, one set
 * under one name each (users.notification_preferences, a subscriber's on
 * newsletter_subscribers.preferences). A choice never made is the default
 * here, on every page and for every message alike. The e-mail consent
 * comes first (Notifier): with it off none of these is sent.
 */
final class MessagePreferences
{
    /** How often the campaign e-mails come: at most twice or once a month. */
    public const FREQUENCIES = ['twice', 'once'];

    public const DEFAULTS = [
        'marketing_frequency' => 'twice',
        'back_in_stock' => true,
        'price_drop' => true,
        'refill' => true,
        'occasions' => true,
        'abandoned_cart' => true,
    ];

    /** The reminder e-mails and the switch that turns each one off. */
    private const SWITCHES = [
        'abandoned-cart' => 'abandoned_cart',
        'abandoned-cart-reminder' => 'abandoned_cart',
        'reorder-reminder' => 'refill',
        'date-reminder' => 'occasions',
    ];

    /**
     * The choices in force: the account's first, then the subscription's,
     * then the defaults.
     *
     * @return array{marketing_frequency: string, back_in_stock: bool, price_drop: bool, refill: bool, occasions: bool, abandoned_cart: bool}
     */
    public static function of(?User $user, ?NewsletterSubscriber $subscriber = null): array
    {
        $stored = [
            ...self::DEFAULTS,
            ...array_intersect_key((array) ($subscriber?->preferences ?? []), self::DEFAULTS),
            ...array_intersect_key((array) ($user?->notification_preferences ?? []), self::DEFAULTS),
        ];

        return [
            'marketing_frequency' => in_array($stored['marketing_frequency'], self::FREQUENCIES, true) ? $stored['marketing_frequency'] : self::DEFAULTS['marketing_frequency'],
            'back_in_stock' => (bool) $stored['back_in_stock'],
            'price_drop' => (bool) $stored['price_drop'],
            'refill' => (bool) $stored['refill'],
            'occasions' => (bool) $stored['occasions'],
            'abandoned_cart' => (bool) $stored['abandoned_cart'],
        ];
    }

    /**
     * The same for a member: with the subscription of their address.
     *
     * @return array{marketing_frequency: string, back_in_stock: bool, price_drop: bool, refill: bool, occasions: bool, abandoned_cart: bool}
     */
    public static function ofMember(User $user): array
    {
        return self::of($user, NewsletterSubscriber::query()->forEmail((string) $user->email)->first());
    }

    /** Whether the person still wants this e-mail; one without a switch of its own is not asked about here. */
    public static function allows(string $template, string $email, ?User $user): bool
    {
        if (! isset(self::SWITCHES[$template])) {
            return true;
        }

        $user ??= User::query()->where('email', $email)->first();

        return self::of($user, NewsletterSubscriber::query()->forEmail($email)->first())[self::SWITCHES[$template]];
    }
}
