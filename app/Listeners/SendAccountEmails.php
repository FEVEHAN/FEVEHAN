<?php

namespace App\Listeners;

use App\Domain\Auth\DataExports;
use App\Domain\Auth\VisitorLocation;
use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Events\AccountCreatedFromOrder;
use App\Events\AccountDeleted;
use App\Events\AccountRegistered;
use App\Events\DataExportRequested;
use App\Events\EmailChanged;
use App\Events\EmailVerificationRequested;
use App\Events\KvkkRequestSubmitted;
use App\Events\LoginCodeRequested;
use App\Events\NewDeviceLogin;
use App\Events\PasskeyAdded;
use App\Events\PasswordChanged;
use App\Events\PasswordResetRequested;
use App\Events\TwoFactorEnabled;
use App\Mail\AccountDeleted as AccountDeletedMail;
use App\Mail\ActivateAccount;
use App\Mail\DataExportReady;
use App\Mail\EmailChanged as EmailChangedMail;
use App\Mail\KvkkRequestReceived;
use App\Mail\LoginCode;
use App\Mail\NewDeviceLogin as NewDeviceLoginMail;
use App\Mail\PasskeyAdded as PasskeyAddedMail;
use App\Mail\PasswordChanged as PasswordChangedMail;
use App\Mail\PasswordReset;
use App\Mail\Support\SignedLinks;
use App\Mail\TwoFactorEnabled as TwoFactorEnabledMail;
use App\Mail\VerifyEmail;
use App\Mail\Welcome;
use App\Models\NotificationLog;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Str;

/**
 * Account and security e-mails (75-emails.md › Hesap, Güvenlik). Security
 * notices cannot be switched off and carry no sign-in link (only the
 * security page); the new-device notice may also go by SMS.
 */
#[DeleteWhenMissingModels]
class SendAccountEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
        private AutomationSettings $settings,
    ) {}

    /** Sign-up: welcome, and the verification link while the address is unverified. */
    public function handleAccountRegistered(AccountRegistered $event): void
    {
        $user = $event->user;

        $this->notifier->send('welcome', $user->email, new Welcome($user), $user, 'welcome:'.$user->id);

        if ($user->email_verified_at === null) {
            $this->notifier->send('verify-email', $user->email, new VerifyEmail($user), $user, $this->verificationKey($user).':registered');
        }
    }

    public function handleEmailVerificationRequested(EmailVerificationRequested $event): void
    {
        $user = $event->user;

        if ($user->email_verified_at !== null && $user->email_verified_at->greaterThan($user->updated_at ?? now()->subYear())) {
            return;
        }

        /* Sign-up sends its own link a moment earlier (AccountRegistered). */
        if ($user->created_at?->greaterThan(now()->subMinutes(5)) && NotificationLog::alreadySent($this->verificationKey($user).':registered')) {
            return;
        }

        $this->notifier->send('verify-email', $user->email, new VerifyEmail($user), $user, $this->verificationKey($user).':'.now()->format('YmdHi'));
    }

    /** An order opened the account (decision 0106): the password link by e-mail and SMS. */
    public function handleAccountCreatedFromOrder(AccountCreatedFromOrder $event): void
    {
        $user = $event->user;
        $order = $event->order;

        $this->notifier->send('activate-account', $user->email, new ActivateAccount($user, $order), $user, 'activate-account:'.$user->id.':'.$order->number);

        $locale = $order->locale ?? $user->locale;
        $message = Locales::in($locale, fn (): string => Str::ascii(trans_choice('{1} :brand: Hesabınız açıldı. Şifrenizi belirlemek için bağlantı :days gün geçerli: :url|[0,*] :brand: Hesabınız açıldı. Şifrenizi belirlemek için bağlantı :days gün geçerli: :url', (int) (SignedLinks::ACTIVATION_DAYS), [
            'brand' => config('shop.brand'),
            'days' => SignedLinks::ACTIVATION_DAYS,
            'url' => SignedLinks::activateAccount($user),
        ])));

        $this->notifier->sms('activate-account', $order->phone ?? $user->phone, $message, $user, 'activate-account-sms:'.$user->id.':'.$order->number);
    }

    public function handleLoginCodeRequested(LoginCodeRequested $event): void
    {
        $this->notifier->send(
            'login-code',
            $event->email,
            new LoginCode($event->email, $event->code, $event->user),
            $event->user,
            'login-code:'.sha1(Str::lower($event->email).'|'.$event->code),
        );
    }

    public function handlePasswordResetRequested(PasswordResetRequested $event): void
    {
        $user = $event->user;

        $this->notifier->send('password-reset', $user->email, new PasswordReset($user, $event->token), $user, 'password-reset:'.$user->id.':'.substr(sha1($event->token), 0, 16));
    }

    /** Raised when the copy is written (DataExports::build): the download link of the newest copy. */
    public function handleDataExportRequested(DataExportRequested $event): void
    {
        $user = $event->user;
        $export = DataExports::latestReady($user);

        if ($export === null) {
            return;
        }

        $this->notifier->send('data-export-ready', $user->email, new DataExportReady($user, (int) $export->size, $export->expires_at), $user, 'data-export-ready:'.$user->id.':'.$export->id);
    }

    public function handleKvkkRequestSubmitted(KvkkRequestSubmitted $event): void
    {
        $request = $event->kvkkRequest;

        $this->notifier->send('kvkk-request-received', (string) $request->email, new KvkkRequestReceived($request), $request->user, 'kvkk-request-received:'.$request->number);
    }

    public function handleAccountDeleted(AccountDeleted $event): void
    {
        $this->notifier->send(
            'account-deleted',
            $event->email,
            new AccountDeletedMail($event->email, $event->firstName, $event->locale),
            null,
            'account-deleted:'.sha1(Str::lower($event->email)).':'.now()->format('YmdHi'),
        );
    }

    public function handleNewDeviceLogin(NewDeviceLogin $event): void
    {
        $user = $event->user;
        $key = 'new-device-login:'.$user->id.':'.substr(sha1($event->device.'|'.$event->ip), 0, 12).':'.now()->format('YmdHi');

        /* The sign-in recorder stored where the device was (CDN country and city headers). */
        $device = $user->devices()->where('ip_address', $event->ip)->latest('id')->first();
        $location = Locales::in($user->locale, fn (): ?string => VisitorLocation::label($device?->location));

        $this->notifier->send(
            'new-device-login',
            $user->email,
            new NewDeviceLoginMail($user, $event->device, $location, $device?->last_login_at ?? now()),
            $user,
            $key,
        );

        if ($this->settings->enabled('security', 'new_device_sms') && filled($user->phone)) {
            $message = Locales::in($user->locale, fn (): string => Str::ascii(__(':brand: Hesabınıza :device ile giriş yapıldı. Siz değilseniz: :url', [
                'brand' => config('shop.brand'),
                'device' => $event->device,
                'url' => route('account-security'),
            ])));

            $this->notifier->sms('new-device-login', $user->phone, $message, $user, $key.':sms');
        }
    }

    public function handlePasskeyAdded(PasskeyAdded $event): void
    {
        $user = $event->user;

        $this->notifier->send('passkey-added', $user->email, new PasskeyAddedMail($user, $event->passkeyName, $event->device, now()), $user, 'passkey-added:'.$user->id.':'.now()->format('YmdHis'));
    }

    public function handleTwoFactorEnabled(TwoFactorEnabled $event): void
    {
        $user = $event->user;

        $this->notifier->send('two-factor-enabled', $user->email, new TwoFactorEnabledMail($user), $user, 'two-factor-enabled:'.$user->id.':'.now()->format('YmdHis'));
    }

    public function handlePasswordChanged(PasswordChanged $event): void
    {
        $user = $event->user;

        $this->notifier->send('password-changed', $user->email, new PasswordChangedMail($user), $user, 'password-changed:'.$user->id.':'.now()->format('YmdHis'));
    }

    /** To the old address: the new one may not be the owner's. */
    public function handleEmailChanged(EmailChanged $event): void
    {
        $user = $event->user;

        $this->notifier->send(
            'email-changed',
            $event->oldEmail,
            new EmailChangedMail($user, $event->oldEmail),
            $user,
            'email-changed:'.$user->id.':'.substr(sha1(Str::lower($event->oldEmail)), 0, 12).':'.now()->format('YmdHi'),
        );
    }

    private function verificationKey(User $user): string
    {
        return 'verify-email:'.$user->id.':'.substr(sha1(Str::lower((string) $user->email)), 0, 12);
    }
}
