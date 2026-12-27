<?php

namespace App\Http\Controllers\Account;

use App\Domain\Reviews\ReviewInbox;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Değerlendirmelerim (pages_account.account_reviews, decision 0104): the
 * reward panel; the products waiting, each with its stars on the line
 * (the choice opens the order's review form with it); what the customer
 * has given and earned so far; the reviews written, with their state and
 * reward.
 */
class ReviewController extends Controller
{
    public function index(Request $request, ReviewInbox $inbox): View
    {
        /** @var User $user */
        $user = $request->user();
        $written = $inbox->written($user);

        return view('pages.account.account-reviews', [
            'pending' => $inbox->pending($user),
            'written' => $written,
            'stats' => $inbox->stats($written),
            'notBought' => $this->notBought($request, $user),
        ]);
    }

    /**
     * The product whose “Değerlendirme Yaz” brought the customer here
     * (?product=slug), when no delivered order of theirs has it: only its
     * buyers review a product, the page says so.
     */
    private function notBought(Request $request, User $user): ?Product
    {
        $slug = $request->query('product');

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        /* The language menu keeps the query: the slug may be the other language's. */
        $product = Product::query()->visible()->whereSlug($slug)->first()
            ?? Product::query()->visible()->where(function (Builder $products) use ($slug): void {
                foreach (Locales::known() as $code) {
                    $products->orWhere('slug->'.$code, $slug);
                }
            })->first();

        if ($product === null) {
            return null;
        }

        $bought = OrderItem::query()
            ->where('product_id', $product->getKey())
            ->where('quantity', '>', 0)
            ->whereHas('order', fn (Builder $orders) => $orders->where('user_id', $user->getKey())->whereNotNull('delivered_at'))
            ->exists();

        return $bought ? null : $product;
    }
}
