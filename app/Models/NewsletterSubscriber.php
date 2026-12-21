<?php

namespace App\Models;

use App\Support\Localization\Locales;
use Database\Factories\NewsletterSubscriberFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A newsletter subscriber (double opt-in): confirmed_at after the e-mail
 * link, unsubscribed_at with the one-click link (token). source is where
 * they signed up (footer, newsletter page, checkout). preferences holds
 * the e-mail preferences of a subscriber without an account
 * (marketing_frequency and the reminder switches).
 */
#[Fillable([
    'email', 'first_name', 'user_id', 'locale', 'source', 'interests', 'preferences', 'token', 'consented_at', 'confirmed_at',
    'unsubscribed_at', 'ip_address',
])]
#[Hidden(['token'])]
class NewsletterSubscriber extends Model
{
    /** @use HasFactory<NewsletterSubscriberFactory> */
    use HasFactory;

    /** Days the double opt-in link stays valid (newsletter page: “bağlantı 7 gün geçerlidir”). */
    public const CONFIRM_DAYS = 7;

    protected static function booted(): void
    {
        static::creating(function (NewsletterSubscriber $subscriber): void {
            $subscriber->email = Str::lower(trim($subscriber->email));
            $subscriber->token = blank($subscriber->token) ? Str::random(40) : $subscriber->token;
        });
    }

    protected function casts(): array
    {
        return [
            'interests' => 'array',
            'preferences' => 'array',
            'consented_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Confirmed and not unsubscribed. @param  Builder<NewsletterSubscriber>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }

    /** The subscriber of an address, in any case. @param  Builder<NewsletterSubscriber>  $query */
    public function scopeForEmail(Builder $query, string $email): void
    {
        $query->where('email', Str::lower(trim($email)));
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    /**
     * The double opt-in link of the newsletter-confirm e-mail
     * (/bulten/onay/?t=…): signed, valid for CONFIRM_DAYS, in the
     * subscriber's language.
     */
    public function confirmUrl(): string
    {
        return Locales::in($this->locale ?: Locales::DEFAULT, fn (): string => URL::temporarySignedRoute(
            'newsletter-confirm',
            now()->addDays(self::CONFIRM_DAYS),
            ['t' => $this->token],
        ));
    }

    /**
     * The e-mail preferences link at the foot of every marketing e-mail and
     * in its List-Unsubscribe header (/e-posta-tercihleri/?t=…): signed and
     * never expiring; t is the address, encrypted, so the link names no one
     * in plain text. The same address answers the one-click unsubscribe
     * (RFC 8058, List-Unsubscribe-Post).
     */
    public static function preferencesUrl(string $email, ?string $locale = null): string
    {
        $token = Crypt::encryptString(Str::lower(trim($email)));

        return Locales::in($locale ?? app()->getLocale(), fn (): string => URL::signedRoute('unsubscribe', ['t' => $token]));
    }

    /** The address a preferences link's t names; null when it was not made here. */
    public static function emailFromPreferencesToken(mixed $token): ?string
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $email = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
