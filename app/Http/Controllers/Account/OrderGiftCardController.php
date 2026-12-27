<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\GiftCardRecipientRequest;
use App\Models\GiftCard;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The gift cards an order bought, while they wait to be sent
 * (pages_account.order_detail; gift card page › “Hediye kartı ne zaman
 * gönderilir?”): the buyer corrects the recipient's name, e-mail address
 * and phone or moves the send day. A card that has gone out is no longer
 * the buyer's to change; the store resends it (panel › Yeniden Gönder).
 */
class OrderGiftCardController extends Controller
{
    public function update(GiftCardRecipientRequest $request, Order $order, GiftCard $giftCard): RedirectResponse
    {
        Gate::authorize('changeGiftCard', $order);

        $changed = DB::transaction(function () use ($request, $order, $giftCard): bool {
            $card = GiftCard::query()
                ->whereKey($giftCard->getKey())
                ->whereIn('order_item_id', $order->items()->select('id'))
                ->lockForUpdate()
                ->first();

            abort_if($card === null, 404);

            if ($card->delivered_at !== null || in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned], true)) {
                return false;
            }

            $card->forceFill([
                'recipient_name' => $request->recipientName(),
                'recipient_email' => $request->recipientEmail(),
                'recipient_phone' => $request->recipientPhone(),
                'deliver_at' => $request->sendDate(),
            ])->save();

            return true;
        });

        $redirect = redirect()->route('order-detail', $order)->setStatusCode(303);

        return $changed
            ? $redirect->with('status', __('Hediye kartının alıcı bilgileri güncellendi.'))
            : $redirect->with('warning', __('Bu hediye kartı gönderildiği için alıcı bilgileri artık değiştirilemez. Yardım için bize yazın.'));
    }
}
