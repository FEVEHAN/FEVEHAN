<?php

namespace App\Http\Controllers\Account;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Notifications\Notifier;
use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\LoyaltyTier;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\ProductType;
use App\Enums\ReferralStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CouponCodeRequest;
use App\Mail\ReferralInvite;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\LoyaltyAccount;
use App\Models\PointEntry;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * What the customer has earned (pages_account.coupons, points, referral):
 * coupons by state with every condition written on them, the points
 * balance with its tier, history and what runs out soon, and the invite
 * link with its invites. The numbers come from config('loyalty') and the
 * customer's rows: the account through LoyaltyService (opened on first
 * visit), the ledger (PointEntry), Referral and Coupon read as they are;
 * the service writes them, these pages only read.
 */
class LoyaltyController extends Controller
{
    /** The coupon tabs: the query value (?durum=) → the state. */
    public const COUPON_TABS = ['available', 'used', 'expired'];

    public function coupons(Request $request): View
    {
        $user = $request->user();
        $groups = $this->couponGroups($user);
        $tab = in_array($request->query('durum'), self::COUPON_TABS, true) ? (string) $request->query('durum') : 'available';

        return view('pages.account.coupons', [
            'tab' => $tab,
            'groups' => $groups,
            'tabs' => collect(self::COUPON_TABS)->map(fn (string $state): array => [
                'label' => match ($state) {
                    'used' => __('Kullanılmış'),
                    'expired' => __('Süresi Dolmuş'),
                    default => __('Kullanılabilir'),
                },
                'href' => $state === 'available' ? route('coupons') : route('coupons', ['durum' => $state]),
                'count' => count($groups[$state]),
                'current' => $state === $tab,
            ])->all(),
        ]);
    }

    /**
     * "Kod Ekle": a code from an e-mail or a campaign joins the account. A
     * personal code of someone else is answered like an unknown one.
     */
    public function storeCoupon(CouponCodeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $coupon = Coupon::query()->forCode($request->code())->first();

        if ($coupon === null || ($coupon->user_id !== null && (int) $coupon->user_id !== (int) $user->getKey())) {
            throw ValidationException::withMessages(['coupon_code' => __('Bu kodla geçerli bir kupon bulamadık.')]);
        }

        if ((int) $coupon->user_id === (int) $user->getKey() || $user->savedCoupons()->whereKey($coupon->getKey())->exists()) {
            return redirect()->route('coupons')->setStatusCode(303)->with('status', __(':code zaten hesabınızda.', ['code' => $coupon->code]));
        }

        if (! $coupon->isUsable()) {
            throw ValidationException::withMessages(['coupon_code' => __('Bu kuponun süresi dolmuş ya da artık geçerli değil.')]);
        }

        $used = $coupon->redemptions()->where('user_id', $user->getKey())->whereNull('reverted_at')->count();

        if ($coupon->usesPerMember() !== null && $used >= $coupon->usesPerMember()) {
            throw ValidationException::withMessages(['coupon_code' => __('Bu kuponu daha önce kullandınız.')]);
        }

        $user->savedCoupons()->syncWithoutDetaching([$coupon->getKey()]);

        return redirect()->route('coupons')->setStatusCode(303)->with('status', $coupon->expires_at !== null
            ? __(':code hesabınıza eklendi; son günü :date.', ['code' => $coupon->code, 'date' => date_text($coupon->expires_at)])
            : __(':code hesabınıza eklendi.', ['code' => $coupon->code]));
    }

    public function points(Request $request, LoyaltyService $loyalty): View
    {
        $user = $request->user();
        $account = $loyalty->account($user);
        $noticeDays = (int) config('loyalty.expiry_notice_days');
        $expiring = $user->pointEntries()->expiringWithin($noticeDays)->get(['id', 'remaining', 'expires_at']);

        return view('pages.account.points', [
            'account' => $account,
            'expiring' => (int) $expiring->sum('remaining'),
            'expiresAt' => $expiring->min('expires_at'),
            'tiers' => $this->tiers($account),
            'history' => $this->history($user),
        ]);
    }

    public function referral(Request $request): View
    {
        $user = $request->user();
        $loyalty = config('loyalty');
        $referrals = $user->referrals()->orderByDesc('opened_at')->orderByDesc('id')->get();
        $counted = $referrals->reject(fn (Referral $referral): bool => $referral->status === ReferralStatus::Cancelled);
        $thisYear = $counted->filter(fn (Referral $referral): bool => ($referral->opened_at ?? $referral->created_at)?->year === now()->year)->count();

        /* Invites the friend has not ordered from yet first, as the customer last saw them. */
        $invites = $referrals->sortBy(fn (Referral $referral): int => match ($referral->status) {
            ReferralStatus::Pending => 0,
            ReferralStatus::Opened => 1,
            ReferralStatus::Rewarded => 2,
            ReferralStatus::Cancelled => 3,
        })->values()->map(fn (Referral $referral): array => [
            'name' => $referral->referred_name,
            'status' => $referral->status,
            'opened_at' => $referral->opened_at,
            'delivered_at' => $referral->delivered_at,
            'points_at' => $referral->delivered_at?->copy()->addDays((int) $loyalty['return_window_days']),
        ]);

        return view('pages.account.referral', [
            'link' => shop_url(route('referral-landing', ['code' => $user->referral_code], false)),
            'invites' => $invites,
            'stats' => [
                'invited' => $counted->count(),
                'earned' => (int) $referrals->where('status', ReferralStatus::Rewarded)->sum('points'),
                'pending' => (int) $referrals->where('status', ReferralStatus::Pending)->sum(fn (Referral $referral): int => $referral->points ?: (int) $loyalty['referral']),
                'left' => max(0, (int) $loyalty['referral_yearly_cap'] - $thisYear),
            ],
        ]);
    }

    /** “Bağlantıyı Bana Gönder”: the invite link to the member's own inbox, ready to forward; once an hour. */
    public function sendReferralLink(Request $request, Notifier $notifier): RedirectResponse
    {
        $user = $request->user();

        $notifier->send('referral-invite', $user->email, new ReferralInvite($user), $user, 'referral-invite:'.$user->getKey().':'.now()->format('YmdH'));

        return redirect()->route('referral', [], 303)->with('status', __('Davet bağlantınızı :email adresine gönderdik; istediğiniz kişiye iletin.', ['email' => $user->email]));
    }

    /**
     * The customer's coupons by state: their own, the codes they added and
     * the ones they used. Used: redeemed on one of their orders (not given
     * back). Expired: not used and past the last day (or switched off).
     *
     * @return array{available: list<array<string, mixed>>, used: list<array<string, mixed>>, expired: list<array<string, mixed>>}
     */
    private function couponGroups(User $user): array
    {
        $redemptions = CouponRedemption::query()
            ->where('user_id', $user->getKey())
            ->whereNull('reverted_at')
            ->with('order')
            ->latest()
            ->latest('id')
            ->get();
        $timesUsed = $redemptions->countBy('coupon_id');
        $redemptions = $redemptions->unique('coupon_id')->keyBy('coupon_id');
        $saved = $user->savedCoupons()->pluck('coupons.id');

        $coupons = Coupon::query()
            ->where(fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->orWhereIn('id', $saved)
                ->orWhereIn('id', $redemptions->keys()))
            ->orderBy('id')
            ->get();

        $groups = ['available' => [], 'used' => [], 'expired' => []];

        foreach ($coupons as $coupon) {
            $redemption = $redemptions->get($coupon->getKey());

            if ($redemption !== null) {
                $groups['used'][] = [
                    'id' => 'cpn-'.$coupon->getKey(),
                    'status' => 'used',
                    'terms' => [],
                    'coupon' => $this->shown($coupon, $redemption->order?->number !== null
                        ? __(':number siparişinde kullanıldı.', ['number' => $redemption->order->number])
                        : __('Bir siparişinizde kullanıldı.'), $redemption->order?->placed_at ?? $redemption->created_at),
                ];

                /* A code that can be used again stays among the available ones too, if it is kept in the account. */
                $spent = $coupon->usesPerMember() !== null && $timesUsed->get($coupon->getKey(), 0) >= $coupon->usesPerMember();

                if ($spent || ! ($saved->contains($coupon->getKey()) || (int) $coupon->user_id === (int) $user->getKey())) {
                    continue;
                }
            }

            if ($coupon->isUsable()) {
                $groups['available'][] = [
                    'id' => 'cpn-'.$coupon->getKey(),
                    'status' => null,
                    'terms' => $this->terms($coupon),
                    'coupon' => $coupon,
                ];
            } elseif ($redemption === null && ($coupon->is_expired || ! $coupon->is_active || $coupon->is_used_up)) {
                $description = rtrim((string) $coupon->description, '.');

                $groups['expired'][] = [
                    'id' => 'cpn-'.$coupon->getKey(),
                    'status' => 'expired',
                    'terms' => [],
                    'coupon' => $this->shown($coupon, $description !== ''
                        ? __(':text; kullanılmadan süresi doldu.', ['text' => $description])
                        : __('Kullanılmadan süresi doldu.'), $coupon->expires_at),
                ];
            }
        }

        /* Used ones newest first, like the orders they were used on. */
        $groups['used'] = collect($groups['used'])->sortByDesc(fn (array $row): int => (int) $row['coupon']->expires_at?->getTimestamp())->values()->all();
        $groups['expired'] = array_reverse($groups['expired']);

        return $groups;
    }

    /**
     * A used or expired coupon as the card shows it: its own source, value
     * and code, with the line and the date of what happened to it.
     */
    private function shown(Coupon $coupon, string $description, mixed $date): object
    {
        return (object) [
            'code' => $coupon->code,
            'type' => $coupon->type,
            'value' => $coupon->value,
            'source' => $coupon->source,
            'source_label' => $coupon->source_label,
            'description' => $description,
            'min_basket' => 0,
            'expires_at' => $date,
        ];
    }

    /**
     * A coupon's three conditions (decision 0102): the minimum basket, what
     * it applies to, what it goes with.
     *
     * @return list<string>
     */
    private function terms(Coupon $coupon): array
    {
        $types = collect((array) $coupon->product_types)
            ->map(fn (string $type): ?string => ProductType::tryFrom($type)?->label())
            ->filter()
            ->implode(', ');

        return [
            $coupon->min_basket > 0 ? __('En az :amount', ['amount' => money($coupon->min_basket)]) : __('Tutardan bağımsız'),
            match (true) {
                $coupon->type === CouponType::FreeShipping => __('Bir sipariş'),
                $types !== '' => __('Yalnız: :types', ['types' => $types]),
                default => __('Bütün ürünlerde'),
            },
            match (true) {
                $coupon->source === CouponSource::Review => __('Tek kullanım'),
                default => __('Puanla birlikte kullanılır'),
            },
        ];
    }

    /**
     * The tiers as plan cards: what reaches each, its rate, the birthday
     * points and its benefits; the customer's own marked "Seviyeniz", the
     * next one with what is left.
     *
     * @return list<array{id: string, title: string, eyebrow: string, featured: bool, flag: ?string, items: list<string>}>
     */
    private function tiers(LoyaltyAccount $account): array
    {
        $current = $account->tier ?? LoyaltyTier::Member;
        $next = $current->next();
        $rows = [];

        foreach (LoyaltyTier::cases() as $index => $tier) {
            $rate = $tier->rate();

            $rows[] = [
                'id' => 'tier-'.$index,
                'title' => $tier->label(),
                'eyebrow' => $tier->threshold() > 0
                    ? trans_choice('{1} Son :months Ayda :amount|[0,*] Son :months Ayda :amount', (int) config('loyalty.tier_window_months'), ['months' => (int) config('loyalty.tier_window_months'), 'amount' => money($tier->threshold())])
                    : __('Üye Olunca'),
                'featured' => $tier === $current,
                'flag' => match (true) {
                    $tier === $current => __('Seviyeniz'),
                    $tier === $next => __(':amount Kaldı', ['amount' => money((int) $account->toNextTier())]),
                    default => null,
                },
                'items' => [
                    trans_choice("Her 10\u{00A0}TL’ye :rate puan", $rate, ['rate' => number_text($rate, fmod($rate, 1.0) == 0.0 ? 0 : 1)]),
                    trans_choice('{1} Doğum gününde :points puan|[0,*] Doğum gününde :points puan', (int) ($tier->birthdayPoints()), ['points' => number_text($tier->birthdayPoints())]),
                    ...$tier->benefits(),
                ],
            ];
        }

        return $rows;
    }

    /**
     * Points history, newest first: an order's points in one row per state
     * ("Bekliyor: ORD-…, 18 Aralık’ta kesinleşir", "Kesinleşti: ORD-…"),
     * everything else as it was written; cancelled rows are left out.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private function history(User $user): array
    {
        return $user->pointEntries()
            ->with('order')
            ->where('status', '!=', PointEntryStatus::Cancelled)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (PointEntry $entry): string => $entry->type === PointEntryType::EarnOrder && $entry->order_id !== null
                ? 'order:'.$entry->order_id.':'.$entry->status->value
                : 'entry:'.$entry->getKey())
            ->map(function (Collection $entries): array {
                /** @var PointEntry $entry */
                $entry = $entries->first();
                $points = (int) $entries->sum('points');
                $expires = $entries->min('expires_at');

                $description = $entry->type === PointEntryType::EarnOrder && $entry->status === PointEntryStatus::Pending && $entry->available_at !== null
                    ? __('Bekliyor: :order, :date:suffix kesinleşir', [
                        'order' => $entry->order?->number ?? ($entry->meta['order_number'] ?? ''),
                        'date' => date_text($entry->available_at, 'day'),
                        'suffix' => tr_suffix(date_text($entry->available_at, 'day')),
                    ])
                    : $entry->description;

                return [
                    date_text($entry->created_at),
                    $description,
                    ($points < 0 ? '−' : '+').number_text(abs($points)),
                    $expires !== null ? date_text($expires) : __('Yok'),
                ];
            })
            ->values()
            ->all();
    }
}
