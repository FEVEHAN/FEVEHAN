<?php

namespace App\Models;

use App\Domain\Orders\RecordNumber;
use App\Enums\LoyaltyTier;
use App\Enums\UserRole;
use App\Models\Concerns\Audited;
use App\Support\Format;
use App\Support\Localization\Locales;
use Database\Factories\UserFactory;
use DateTimeInterface;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Concerns\InteractsWithEmailAuthentication;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * A customer or a member of the panel team. An order opens an account
 * with no password (decision 0106): password and email_verified_at are
 * null until the customer sets a password from the e-mailed link. Not
 * MustVerifyEmail: verification is asked where it matters, not on login.
 * is_admin and role are not fillable: only the panel's user pages write
 * them (CreateAdmin, EditAdmin; decision 0190).
 */
#[Fillable([
    'customer_number', 'first_name', 'last_name', 'email', 'phone', 'phone_country', 'password', 'locale',
    'birth_date', 'email_verified_at', 'phone_verified_at', 'marketing_email', 'marketing_sms',
    'marketing_phone', 'marketing_consented_at', 'referral_code', 'referred_by_id', 'notification_preferences',
    'scent_profile', 'password_changed_at', 'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication, HasName
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, InteractsWithEmailAuthentication, Notifiable;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'locale' => 'tr',
        'is_admin' => false,
        'role' => 'customer',
        'marketing_email' => false,
        'marketing_sms' => false,
        'marketing_phone' => false,
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->isDirty('birth_date')) {
                $user->birth_date_set_at = $user->birth_date === null ? null : now();
            }
        });

        static::saved(function (User $user): void {
            if ($user->wasChanged(['locale', 'email'])) {
                $user->alignNewsletterLanguage();
            }
        });

        static::created(function (User $user): void {
            $user->alignNewsletterLanguage();
        });

        static::created(function (User $user): void {
            if (! $user->is_admin) {
                Occasion::query()->where('default_on', true)->whereNotNull('next_date')->get()->each(fn (Occasion $occasion) => $user->reminders()->create([
                    'kind' => 'occasion',
                    'occasion_id' => $occasion->getKey(),
                    'remind_on' => $occasion->next_date,
                    'repeats_yearly' => true,
                    'days_before' => 7,
                    'is_active' => true,
                ]));
            }
        });

        static::creating(function (User $user): void {
            if (blank($user->customer_number)) {
                $user->customer_number = RecordNumber::next('MUS');
            }

            if (blank($user->referral_code)) {
                $user->referral_code = static::newReferralCode($user->first_name);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'birth_date_set_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'marketing_consented_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'role' => UserRole::class,
            'marketing_email' => 'boolean',
            'marketing_sms' => 'boolean',
            'marketing_phone' => 'boolean',
            'notification_preferences' => 'array',
            'scent_profile' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin;
    }

    public function getFilamentName(): string
    {
        return $this->full_name;
    }

    /** "Elif Demir". */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /** "ED": the avatar letters, in Turkish upper case ("ilker ışık" → "İI"). */
    protected function initials(): Attribute
    {
        return Attribute::get(fn (): string => mb_strtoupper(str_replace(
            ['i', 'ı'],
            ['İ', 'I'],
            mb_substr(trim((string) $this->first_name), 0, 1).mb_substr(trim((string) $this->last_name), 0, 1),
        )));
    }

    /** "Elif D.": the name on a public review or a shared list. */
    protected function shortName(): Attribute
    {
        return Attribute::get(fn (): string => Format::shortName((string) $this->first_name, $this->last_name));
    }

    /** An account opened by an order that has no password yet. */
    protected function isActivated(): Attribute
    {
        return Attribute::get(fn (): bool => $this->password !== null);
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    public function tier(): LoyaltyTier
    {
        return $this->loyaltyAccount?->tier ?? LoyaltyTier::Member;
    }

    /** @return HasMany<Address, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return HasOne<Address, $this> */
    public function defaultAddress(): HasOne
    {
        return $this->hasOne(Address::class)->where('is_default', true);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<ReturnRequest, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    /** @return HasMany<Passkey, $this> */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /** Two-step verification (an authenticator app) is on: Güvenlik › İki Adımlı Doğrulama. */
    public function hasTwoFactor(): bool
    {
        return filled($this->app_authentication_secret);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasOne<Wishlist, $this> */
    public function wishlist(): HasOne
    {
        return $this->hasOne(Wishlist::class);
    }

    /** @return HasMany<Cart, $this> */
    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    /** @return HasMany<StockAlert, $this> */
    public function stockAlerts(): HasMany
    {
        return $this->hasMany(StockAlert::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** @return HasMany<PaymentMethod, $this> */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    /** @return HasMany<Coupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    /**
     * Public codes the member added to the account (coupons page › "Kod Ekle").
     *
     * @return BelongsToMany<Coupon, $this>
     */
    public function savedCoupons(): BelongsToMany
    {
        return $this->belongsToMany(Coupon::class)->withTimestamps();
    }

    /** @return HasMany<GiftCard, $this> */
    public function giftCards(): HasMany
    {
        return $this->hasMany(GiftCard::class);
    }

    /** @return HasOne<LoyaltyAccount, $this> */
    public function loyaltyAccount(): HasOne
    {
        return $this->hasOne(LoyaltyAccount::class);
    }

    /** @return HasMany<PointEntry, $this> */
    public function pointEntries(): HasMany
    {
        return $this->hasMany(PointEntry::class);
    }

    /** @return HasMany<Referral, $this> */
    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_id');
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** @return HasMany<ProductView, $this> */
    public function productViews(): HasMany
    {
        return $this->hasMany(ProductView::class);
    }

    /** The panel team's internal notes on the customer, newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }

    /** Devices the customer signed in from (new-device e-mail). @return HasMany<UserDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /** Sign-ins and refused attempts (Güvenlik › Son Girişler). @return HasMany<LoginActivity, $this> */
    public function loginActivities(): HasMany
    {
        return $this->hasMany(LoginActivity::class);
    }

    /** KVKK data copies. @return HasMany<DataExport, $this> */
    public function dataExports(): HasMany
    {
        return $this->hasMany(DataExport::class);
    }

    /** Asked to be deleted: closed now, erased 30 days later unless the customer signs in. */
    public function isClosing(): bool
    {
        return $this->deletion_requested_at !== null;
    }

    /** Accounts whose deletion was asked for before the given time. @param  Builder<User>  $query */
    public function scopeDeletionDue(Builder $query, DateTimeInterface $before): void
    {
        $query->whereNotNull('deletion_requested_at')->where('deletion_requested_at', '<=', $before);
    }

    /** @param  Builder<User>  $query */
    public function scopeAdmins(Builder $query): void
    {
        $query->where('is_admin', true);
    }

    /**
     * The member's language (users.locale): the language of every message
     * the account receives later (e-mail, SMS, push, the newsletter). It is
     * written when the account opens, when the member signs in on a page of
     * another language (App\Listeners\RecordSignIn) and when they choose one
     * in İletişim Tercihlerim. Only a language that is on is taken; staff
     * keep theirs (for them the column is the panel's language). Written
     * without touching updated_at or raising model events.
     */
    public function useLanguage(string $locale): bool
    {
        if ($this->is_admin || ! Locales::isActive($locale)) {
            return false;
        }

        if ($this->locale !== $locale) {
            $this->newQuery()->toBase()->where($this->getKeyName(), $this->getKey())->update(['locale' => $locale]);
            $this->setAttribute('locale', $locale)->syncOriginalAttribute('locale');
        }

        $this->alignNewsletterLanguage();

        return true;
    }

    /**
     * The newsletter subscription of the same address speaks the member's
     * language: otherwise the address would be in the audience of both
     * languages (AudienceQuery reads the subscriber's and the member's).
     */
    public function alignNewsletterLanguage(): void
    {
        if ($this->is_admin || blank($this->email) || blank($this->locale)) {
            return;
        }

        NewsletterSubscriber::query()
            ->forEmail((string) $this->email)
            ->where('locale', '!=', $this->locale)
            ->update(['locale' => $this->locale]);
    }

    /** The language kept for an address that has a customer account; else the given one (the page's). */
    public static function languageOf(string $email, string $fallback): string
    {
        $locale = static::query()->customers()->where('email', Str::lower(trim($email)))->value('locale');

        return is_string($locale) && Locales::isActive($locale) ? $locale : $fallback;
    }

    /** @param  Builder<User>  $query */
    public function scopeCustomers(Builder $query): void
    {
        $query->where('role', UserRole::Customer);
    }

    /** "elif250": the first name and a number, unique (the invite link /davet/elif250/). */
    public static function newReferralCode(?string $firstName): string
    {
        $base = Str::slug(Format::lower((string) $firstName)) ?: 'davet';

        do {
            $code = Str::limit($base, 20, '').random_int(100, 999);
        } while (static::query()->where('referral_code', $code)->exists());

        return $code;
    }
}
