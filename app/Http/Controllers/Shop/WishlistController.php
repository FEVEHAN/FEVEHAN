<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Notifications\MessagePreferences;
use App\Domain\Notifications\Notifier;
use App\Domain\Product\WishlistEntry;
use App\Domain\Product\WishlistService;
use App\Enums\ProductType;
use App\Enums\SortOption;
use App\Http\Requests\Shop\WishlistNotificationsRequest;
use App\Http\Requests\Shop\WishlistToggleRequest;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\User;
use App\Models\Wishlist;
use App\View\Storefront;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Favourites (decision 0116; pages_shop.py › wishlist, wishlist_empty;
 * pages_promo.py › shared_wishlist). Why people come back: did a price
 * drop, is it back, buy it now, show it to someone. So each card says what
 * changed for this customer, what can be bought goes to the cart in one
 * go, a member's list can be shared (and the link revoked) and its alerts
 * switched here. A guest's list lives on this device and joins the
 * account at sign in (App\Listeners\MergeWishlistOnLogin).
 *
 * toggle: the heart on every card and in the buy box. With JavaScript it
 * posts in the background (storefront.js postInBackground) and turns
 * itself on or off when the answer is OK (JSON: whether it is on the list
 * and the count); without it, 303 back to the page it was pressed on.
 */
class WishlistController
{
    /** The wishlist's sort orders (pages_shop.py › WISHLIST_SORTS). */
    private const SORTS = ['added', 'price_drop', 'price_asc', 'price_desc'];

    /** Cards in “Favorilerinize Benzer” and “Çok Satanlar”. */
    private const RAIL = 8;

    public function __construct(
        private readonly WishlistService $wishlist,
        private readonly Notifier $notifier,
    ) {}

    public function index(Request $request, Storefront $storefront): Response
    {
        $user = $this->user($request);
        $entries = $this->wishlist->entries($user);
        $crumbs = [[__('Ana Sayfa'), route('home')], [__('Favorilerim'), null]];

        if ($entries->isEmpty()) {
            return response()->view('pages.shop.wishlist-empty', [
                'crumbs' => $crumbs,
                'storefront' => $storefront,
                'bestSellers' => Product::query()->visible()->withCardData()->whereNotIn('type', [ProductType::GiftCard])->sorted(SortOption::BestSelling)->limit(self::RAIL)->get(),
            ]);
        }

        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'added';
        $entries = $this->sorted($entries, $sort);
        $dropped = $entries->filter(fn (WishlistEntry $entry): bool => $entry->priceDrop() > 0 && ! $this->isSoldOut($entry))->values();
        $owned = $user?->wishlist()->first();
        $families = $this->families($entries);
        $emailConsent = $user !== null && $this->notifier->hasMarketingConsent((string) $user->email, $user);
        $preferences = $user !== null ? MessagePreferences::ofMember($user) : MessagePreferences::DEFAULTS;

        return response()->view('pages.shop.wishlist', [
            'crumbs' => $crumbs,
            'entries' => $entries,
            'products' => new EloquentCollection($entries->map(fn (WishlistEntry $entry): Product => $entry->product)->all()),
            'notes' => $this->notes($entries, $emailConsent && $preferences['back_in_stock']),
            'buyable' => $entries->filter(fn (WishlistEntry $entry): bool => WishlistService::addsToCart($entry))->values(),
            'dropped' => $dropped,
            'sort' => $sort,
            'user' => $user,
            'shared' => $owned instanceof Wishlist && filled($owned->share_token) ? $owned : null,
            'emailConsent' => $emailConsent,
            'preferences' => $preferences,
            'similar' => $this->similar($entries, $families),
            'families' => $families,
        ]);
    }

    public function toggle(WishlistToggleRequest $request): JsonResponse|RedirectResponse
    {
        $user = $this->user($request);
        $product = $request->product();
        $added = $this->wishlist->toggle($product, $request->variant(), $user);
        $message = $added ? __('Favorilere eklendi.') : __('Favorilerden çıkarıldı.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $message,
                'in_wishlist' => $added,
                'count' => $this->wishlist->count($user),
            ]);
        }

        return redirect()->to(url()->previous($product->url), 303)->with('status', $message);
    }

    /** Shares the member's list: a link anyone can open, until it is revoked. */
    public function share(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if ($user === null) {
            return $this->signInFirst();
        }

        $this->wishlist->share($user);

        return redirect()->to(route('wishlist').'#paylas', 303)
            ->with('status', __('Listeniz paylaşıma açıldı; bağlantıyı kopyalayıp gönderebilirsiniz.'));
    }

    /** The shared link stops working at once; sharing again makes a new one. */
    public function unshare(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if ($user === null) {
            return $this->signInFirst();
        }

        $this->wishlist->unshare($user);

        return redirect()->to(route('wishlist').'#paylas', 303)
            ->with('status', __('Paylaşım kapatıldı; eski bağlantı artık çalışmıyor.'));
    }

    /**
     * A shared list (/favoriler/paylasilan/?t=…): its products and how to
     * send one as a gift without seeing the owner's address. Each visit
     * but the owner's own is counted.
     */
    public function shared(Request $request): Response
    {
        $wishlist = $this->wishlist->shared((string) $request->query('t', ''));

        abort_if($wishlist === null || $wishlist->user === null, 404);

        if ($this->user($request)?->isNot($wishlist->user) ?? true) {
            Wishlist::query()->whereKey($wishlist->getKey())->increment('share_opened');
        }

        $entries = $this->wishlist->entriesOf($wishlist);

        return response()->view('pages.shop.shared-wishlist', [
            'owner' => (string) $wishlist->user->first_name,
            'products' => new EloquentCollection($entries->map(fn (WishlistEntry $entry): Product => $entry->product)->all()),
        ]);
    }

    /** “Size Haber Verelim”: the favourites' price drop and restock e-mails. */
    public function notifications(WishlistNotificationsRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill([
            'notification_preferences' => array_merge((array) ($user->notification_preferences ?? []), $request->preferences()),
        ])->save();

        return redirect()->to(route('wishlist').'#bildirimler', 303)
            ->with('status', __('Bildirim tercihleriniz kaydedildi.'));
    }

    private function user(Request $request): ?User
    {
        return $request->user() instanceof User ? $request->user() : null;
    }

    /** A guest's list stays on the device; sharing it needs an account. */
    private function signInFirst(): RedirectResponse
    {
        redirect()->setIntendedUrl(route('wishlist').'#paylas');

        return redirect()->route('login', [], 303);
    }

    /**
     * @param  Collection<int, WishlistEntry>  $entries
     * @return Collection<int, WishlistEntry>
     */
    private function sorted(Collection $entries, string $sort): Collection
    {
        return match ($sort) {
            'price_drop' => $entries->sortByDesc(fn (WishlistEntry $entry): int => $entry->priceDrop())->values(),
            'price_asc' => $entries->sortBy(fn (WishlistEntry $entry): int => (int) $entry->currentPrice())->values(),
            'price_desc' => $entries->sortByDesc(fn (WishlistEntry $entry): int => (int) $entry->currentPrice())->values(),
            default => $entries->sortByDesc(fn (WishlistEntry $entry): int => $entry->addedAt->getTimestamp())->values(),
        };
    }

    /**
     * Each card's line (pages_shop.py › wishlist_notes): watched while sold
     * out, cheaper since it was saved, the last few in stock. $watched: the
     * member is written to when a favourite is back; without it a sold-out
     * card offers "Gelince Haber Ver" instead of a promise.
     *
     * @param  Collection<int, WishlistEntry>  $entries
     * @return array<string, array{0: string, 1: string}>
     */
    private function notes(Collection $entries, bool $watched): array
    {
        $notes = [];

        foreach ($entries as $entry) {
            $variant = $entry->stockVariant();
            $slug = (string) $entry->product->slug;

            if ($this->isSoldOut($entry)) {
                if ($watched) {
                    $notes[$slug] = [__('Stoka girince e-postayla haber veririz'), 'info'];
                } elseif (! $entry->product->is_sold_out) {
                    $notes[$slug] = [__('Kaydettiğiniz boyut tükendi'), 'warning'];
                }
            } elseif ($entry->priceDrop() > 0) {
                $notes[$slug] = [__('Eklediğinizden beri :amount düştü', ['amount' => money($entry->priceDrop())]), 'success'];
            } elseif ($variant?->is_low_stock) {
                $notes[$slug] = [__('Stokta son :count ürün', ['count' => (int) $variant->stock]), 'warning'];
            }
        }

        return $notes;
    }

    private function isSoldOut(WishlistEntry $entry): bool
    {
        return $entry->product->is_sold_out || (bool) $entry->variant?->is_sold_out;
    }

    /**
     * “Favorilerinize Benzer”: the scent families on the list and the
     * families beside them, nothing on the list, nothing sold out.
     *
     * @param  Collection<int, WishlistEntry>  $entries
     * @param  EloquentCollection<int, ScentFamily>  $families
     * @return EloquentCollection<int, Product>
     */
    private function similar(Collection $entries, EloquentCollection $families): EloquentCollection
    {
        $familyIds = $families->pluck('id')->all();

        if ($familyIds === []) {
            return new EloquentCollection;
        }

        $neighbourKeys = $families->flatMap(fn (ScentFamily $family): array => (array) ($family->neighbours ?? []))->unique()->values()->all();
        $neighbourIds = $neighbourKeys === [] ? [] : ScentFamily::query()->whereIn('key', $neighbourKeys)->pluck('id')->all();

        return Product::query()
            ->visible()
            ->withCardData()
            ->whereIn('scent_family_id', array_values(array_unique([...$familyIds, ...$neighbourIds])))
            ->whereKeyNot($entries->map(fn (WishlistEntry $entry): int => (int) $entry->product->getKey())->all())
            ->whereNotIn('type', [ProductType::GiftCard, ProductType::Accessory])
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->limit(self::RAIL * 2)
            ->get()
            ->reject(fn (Product $product): bool => $product->is_sold_out)
            ->take(self::RAIL)
            ->values();
    }

    /**
     * The scent families of the products on the list.
     *
     * @param  Collection<int, WishlistEntry>  $entries
     * @return EloquentCollection<int, ScentFamily>
     */
    private function families(Collection $entries): EloquentCollection
    {
        $ids = array_values(array_unique(array_filter(Arr::map(
            $entries->all(),
            fn (WishlistEntry $entry): ?int => $entry->product->scent_family_id !== null ? (int) $entry->product->scent_family_id : null,
        ))));

        return $ids === [] ? new EloquentCollection : ScentFamily::query()->whereKey($ids)->orderBy('sort')->get();
    }
}
