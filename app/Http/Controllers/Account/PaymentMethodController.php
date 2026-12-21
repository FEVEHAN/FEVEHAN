<?php

namespace App\Http\Controllers\Account;

use App\Events\SavedCardRemoved;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\GiftCardCodeRequest;
use App\Models\GiftCard;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Saved cards (pages_account.payment_methods): why they are safe, each
 * card as the customer knows it with its expiry and the default, the gift
 * card balance. A card is added at payment ("Kartımı kaydet", the payment
 * provider's form; app/Domain/Payments); here it is only listed, made the
 * default or removed. One default card per customer.
 */
class PaymentMethodController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $cards = $user->paymentMethods()->orderByDesc('is_default')->orderByDesc('created_at')->orderByDesc('id')->get();
        $giftCards = $user->giftCards()->usable()->orderBy('expires_at')->get();

        return view('pages.account.payment-methods', [
            'cards' => $cards,
            'giftBalance' => (int) $giftCards->sum('balance'),
            'giftExpiresAt' => $giftCards->first()?->expires_at,
        ]);
    }

    public function makeDefault(Request $request, PaymentMethod $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        DB::transaction(function () use ($request, $card): void {
            $request->user()->paymentMethods()->whereKeyNot($card->getKey())->where('is_default', true)->update(['is_default' => false]);
            $card->forceFill(['is_default' => true])->save();
        });

        return redirect()->route('payment-methods')->setStatusCode(303)
            ->with('status', __(':card varsayılan kartınız oldu.', ['card' => $card->label]));
    }

    public function destroy(Request $request, PaymentMethod $card): RedirectResponse
    {
        Gate::authorize('delete', $card);

        $user = $request->user();
        $label = $card->label;
        $subscribed = $card->subscriptions()->exists();

        DB::transaction(function () use ($user, $card): void {
            $wasDefault = $card->is_default;

            /* A subscription paid by this card loses it (payment_method_id → null) and asks for a new one. */
            $card->delete();

            if ($wasDefault) {
                $this->promoteNextCard($user);
            }
        });

        SavedCardRemoved::dispatch($user, (string) $card->provider, (string) $card->token, $label);

        return redirect()->route('payment-methods')->setStatusCode(303)->with('status', $subscribed
            ? __(':card kaldırıldı. Aboneliğiniz bu karttan ödeniyordu; bir sonraki ödemeden önce yeni kart seçmeniz istenecek.', ['card' => $label])
            : __(':card kaldırıldı.', ['card' => $label]));
    }

    /**
     * "Bakiyeye Ekle": a gift card's code joins the account, so its balance
     * comes off at payment by itself. A card already on another account is
     * refused without saying whose.
     */
    public function redeemGiftCard(GiftCardCodeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $card = GiftCard::query()->where('code', $request->code())->first();

        if ($card === null) {
            throw ValidationException::withMessages(['gift_card_code' => __('Bu kodla bir hediye kartı bulamadık. Kodu e-postadaki gibi yazın.')]);
        }

        if ($card->user_id !== null && (int) $card->user_id !== (int) $user->getKey()) {
            throw ValidationException::withMessages(['gift_card_code' => __('Bu hediye kartı başka bir hesaba eklenmiş. Yardım için bize yazın.')]);
        }

        if (! $card->isUsable()) {
            throw ValidationException::withMessages(['gift_card_code' => __('Bu hediye kartının süresi dolmuş ya da bakiyesi kalmamış.')]);
        }

        if ((int) $card->user_id === (int) $user->getKey()) {
            return redirect()->route('payment-methods')->setStatusCode(303)->with('status', __('Bu hediye kartı zaten hesabınızda.'));
        }

        $card->forceFill(['user_id' => $user->getKey()])->save();

        return redirect()->route('payment-methods')->setStatusCode(303)
            ->with('status', __('Hediye kartı hesabınıza eklendi: :amount bakiye.', ['amount' => money($card->balance)]));
    }

    /** The card that becomes the default when the default is removed: the newest one left. */
    private function promoteNextCard(User $user): void
    {
        $next = $user->paymentMethods()->orderByDesc('created_at')->orderByDesc('id')->first();

        $next?->forceFill(['is_default' => true])->save();
    }
}
