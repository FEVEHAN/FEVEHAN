<?php

namespace App\Http\Controllers\Account;

use App\Domain\Auth\AccountDeletion;
use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\DataExports;
use App\Domain\Auth\ExpiredLink;
use App\Domain\Auth\RecentLogin;
use App\Enums\OrderStatus;
use App\Enums\SubscriptionStatus;
use App\Events\EmailChanged;
use App\Events\EmailVerificationRequested;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DeleteAccountRequest;
use App\Http\Requests\Auth\ProfileUpdateRequest;
use App\Models\DataExport;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Propaganistas\LaravelPhone\PhoneNumber;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Hesap Bilgilerim (pages_account.profile): name, birth date, e-mail and
 * phone; the KVKK data copy (asked here, downloaded from the e-mail's
 * signed link) and the way to Hesabı Sil (pages_member.delete_account),
 * which closes the account now and erases it 30 days later.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $export = DataExports::latestReady($user);

        return view('pages.account.profile', [
            'user' => $user,
            'phone' => self::nationalPhone($user->phone, $user->phone_country),
            'birthMax' => now()->subYears(16)->toDateString(),
            'export' => $export,
            /* On the page the link speaks the page's language (the e-mail's link speaks the member's: AuthLinks::dataExport). */
            'exportUrl' => $export !== null
                ? URL::temporarySignedRoute('data-export', $export->expires_at ?? now()->addDays(DataExport::DOWNLOAD_DAYS), ['t' => $export->token])
                : null,
            'exportPending' => $export === null && $user->dataExports()->whereNull('ready_at')->exists(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $oldEmail = (string) $user->email;
        $user->fill($request->profileAttributes());
        $emailChanged = $user->isDirty('email');

        if (($emailChanged || $user->isDirty('phone')) && ! RecentLogin::isFresh($request, $user)) {
            RecentLogin::intend($request, route('profile'));

            RecentLogin::hold($request, $request->except('_token', '_method', 'password'));

            return redirect()->route('password.confirm', [], Response::HTTP_SEE_OTHER);
        }

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if ($user->isDirty('phone')) {
            $user->phone_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            EmailChanged::dispatch($user, $oldEmail);
            EmailVerificationRequested::dispatch($user);

            return redirect()->to(route('profile').'#pf-contact', Response::HTTP_SEE_OTHER)
                ->with('status', __('Bilgileriniz kaydedildi. :email adresine doğrulama bağlantısı gönderdik.', ['email' => $user->email]));
        }

        return redirect()->to(route('profile'), Response::HTTP_SEE_OTHER)
            ->with('status', __('Bilgileriniz kaydedildi.'));
    }

    /** POST data-export.store: the copy is prepared in the background and e-mailed. */
    public function requestExport(Request $request, DataExports $exports): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $exports->request($user);

        return redirect()->to(route('profile').'#pf-data', Response::HTTP_SEE_OTHER)
            ->with('status', trans_choice('{1} Veri kopyanızı hazırlıyoruz. Hazır olunca :email adresine indirme bağlantısı göndereceğiz; bağlantı :days gün geçerli.|[0,*] Veri kopyanızı hazırlıyoruz. Hazır olunca :email adresine indirme bağlantısı göndereceğiz; bağlantı :days gün geçerli.', (int) (DataExport::DOWNLOAD_DAYS), [
                'email' => $user->email,
                'days' => DataExport::DOWNLOAD_DAYS,
            ]));
    }

    /** GET data-export: the zip, through the e-mail's signed link, for its owner only. */
    public function export(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $request->hasValidSignature()) {
            return ExpiredLink::response($request, $user->email);
        }

        $export = DataExport::query()
            ->where('token', (string) $request->query('t', ''))
            ->first();

        abort_if($export === null || (int) $export->user_id !== (int) $user->getKey(), Response::HTTP_NOT_FOUND);

        if (! $export->isReady() || $export->isExpired() || ! Storage::disk(DataExports::DISK)->exists((string) $export->path)) {
            return ExpiredLink::response($request, $user->email);
        }

        $export->forceFill(['downloaded_at' => now()])->save();

        return Storage::disk(DataExports::DISK)->download((string) $export->path, DataExports::downloadName($export), [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function deleteForm(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $account = $user->loyaltyAccount;
        $points = (int) ($account?->balance_available ?? 0);
        $coupons = $user->coupons()->active()->count();
        $giftBalance = (int) $user->giftCards()->where('is_active', true)->sum('balance');

        return view('pages.account.delete-account', [
            'user' => $user,
            'hasOrders' => $user->orders()->exists(),
            'openOrders' => $user->orders()
                ->whereIn('status', [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped])
                ->latest('placed_at')
                ->get(),
            'points' => $points,
            'pointsValue' => $account?->balanceValue() ?? 0,
            'coupons' => $coupons,
            'giftBalance' => $giftBalance,
            'subscription' => $user->subscriptions()
                ->with('variant.product')
                ->whereIn('status', [SubscriptionStatus::Active])
                ->orderBy('next_delivery_at')
                ->first(),
            'graceDays' => AccountDeletion::GRACE_DAYS,
        ]);
    }

    public function destroy(DeleteAccountRequest $request, AccountDeletion $deletion): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deletion->close($user, $request->validated('reason'), $request->validated('note'));

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(route('home'), Response::HTTP_SEE_OTHER)
            ->with('status', trans_choice('{1} Hesabınız kapatıldı ve :days gün sonra kalıcı olarak silinecek. Bu sürede giriş yaparsanız silme iptal olur.|[0,*] Hesabınız kapatıldı ve :days gün sonra kalıcı olarak silinecek. Bu sürede giriş yaparsanız silme iptal olur.', (int) (AccountDeletion::GRACE_DAYS), ['days' => AccountDeletion::GRACE_DAYS]));
    }

    /** "+905320000000" → "532 000 00 00" (the number as typed into the one box). */
    public static function nationalPhone(?string $phone, ?string $country): ?string
    {
        if (blank($phone)) {
            return null;
        }

        try {
            $national = (new PhoneNumber((string) $phone, $country ?: 'TR'))->formatNational();
        } catch (Throwable) {
            return (string) $phone;
        }

        return ($country ?: 'TR') === 'TR' ? ltrim($national, '0') : $national;
    }

    /** "+905320000000" → "+90 532 ••• •• 00". */
    public static function maskedPhone(?string $phone, ?string $country): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $dial = (string) (config('shop.phone_countries')[$country ?: 'TR'] ?? config('shop.phone_countries_more')[$country ?: 'TR'] ?? '');
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        $national = $dial !== '' && str_starts_with($digits, ltrim($dial, '+')) ? substr($digits, strlen(ltrim($dial, '+'))) : $digits;

        return trim($dial.' '.substr($national, 0, 3).' ••• •• '.substr($national, -2));
    }
}
