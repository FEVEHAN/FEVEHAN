<?php

namespace App\Domain\Returns;

use App\Domain\Reviews\PhotoEncoder;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Events\ReturnRequested;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Rules\Iban;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Opens a return (IAD-2026-000046) from the return form
 * (pages_account.return_request): the chosen lines and units, a reason
 * per line (optional), how the parcel comes back, where the money goes.
 * The carrier's drop-off code is given at once, valid for
 * config shop.return_code_days; the e-mail (return-received) follows the
 * ReturnRequested event. Photos of a damaged or wrong item are kept with
 * the return (private disk) for the team. A room spray line needs the
 * customer's statement that it is unopened; an order paid by transfer or
 * at the door keeps the IBAN the money goes back to.
 */
class ReturnRequestService
{
    /** Where the drop-off code comes from when the order has no carrier. */
    public const DEFAULT_CARRIER = 'yurtici';

    public function __construct(private readonly PhotoEncoder $photos) {}

    /**
     * @param  array<int, int>  $quantities  order item id => units to return
     * @param  array<int, string|null>  $reasons  order item id => reason code
     * @param  list<UploadedFile>  $photos
     * @param  array{receipt: GiftReceipt, name: string, email: string, exchange?: array<int, int>}|null  $gift  the gift's recipient,
     *                                                                                                           from the gift receipt: the receipt's lines and
     *                                                                                                           validity count instead of the order's window
     * @param  list<int>  $unopened  order item ids the customer states are unopened (a room spray comes back only so)
     * @param  array{iban: string, holder: string}|null  $account  where the money goes for an order paid by transfer or at the door
     *
     * @throws ValidationException
     */
    public function create(Order $order, array $quantities, array $reasons, string $returnMethod, string $refundTo, array $photos = [], ?array $gift = null, array $unopened = [], ?array $account = null): ReturnRequest
    {
        $order->loadMissing(['items.product', 'returns.items']);
        $window = new ReturnWindow($order);

        if ($gift !== null) {
            $quantities = $this->withinReceipt($gift['receipt'], $quantities);

            if (! $gift['receipt']->isValid()) {
                throw ValidationException::withMessages([
                    'items' => __('Bu hediye fişinin süresi doldu. Üründe bir sorun varsa bize yazın.'),
                ]);
            }
        } elseif ($window->deadline() === null || now()->greaterThan($window->deadline())) {
            throw ValidationException::withMessages([
                'items' => __('Bu siparişin iade süresi doldu. Üründe bir sorun varsa bize yazın.'),
            ]);
        }

        $lines = [];

        foreach ($order->items as $item) {
            $units = (int) ($quantities[(int) $item->getKey()] ?? 0);

            if ($units <= 0) {
                continue;
            }

            if ($units > $window->returnableQuantity($item)) {
                throw ValidationException::withMessages([
                    'items' => $window->blockNote($item) ?? __('Seçtiğiniz ürünlerden biri iade edilemiyor. Seçiminizi kontrol edin.'),
                ]);
            }

            if ($window->needsUnopenedDeclaration($item) && ! in_array((int) $item->getKey(), $unopened, true)) {
                throw ValidationException::withMessages([
                    'unopened.'.$item->getKey() => __('Oda spreyini iade etmek için ambalajının açılmadığını onaylayın.'),
                ]);
            }

            $lines[] = [$item, $units];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => __('İade etmek istediğiniz en az bir ürünü seçin.')]);
        }

        $toAccount = $gift === null && $refundTo === 'original' && $window->needsRefundAccount() ? $account : null;

        $return = DB::transaction(function () use ($order, $lines, $reasons, $returnMethod, $refundTo, $window, $gift, $unopened, $toAccount): ReturnRequest {
            $firstReason = collect($lines)
                ->map(fn (array $line): ?string => $reasons[(int) $line[0]->getKey()] ?? null)
                ->first(fn (?string $reason): bool => filled($reason)) ?? 'other';

            $return = ReturnRequest::query()->create([
                'order_id' => $order->getKey(),
                'user_id' => $gift === null ? $order->user_id : null,
                'gift_receipt_id' => $gift !== null ? $gift['receipt']->getKey() : null,
                'contact_name' => $gift !== null ? trim($gift['name']) : null,
                'contact_email' => $gift !== null ? mb_strtolower(trim($gift['email'])) : null,
                'status' => ReturnStatus::Requested,
                'resolution' => ($gift['exchange'] ?? []) !== [] ? ReturnResolution::Exchange : ReturnResolution::Refund,
                'reason' => $firstReason,
                'refund_amount' => $window->refundFor(collect($lines)->mapWithKeys(fn (array $line): array => [(int) $line[0]->getKey() => $line[1]])->all(), null, $gift === null),
                'refund_to' => $refundTo,
                'refund_iban' => $toAccount !== null ? Iban::normalize($toAccount['iban']) : null,
                'refund_account_holder' => $toAccount !== null ? trim($toAccount['holder']) : null,
                'return_method' => $returnMethod,
                'return_code' => $this->newCode(),
                'return_code_expires_at' => now()->addDays((int) config('shop.return_code_days'))->toDateString(),
                'carrier' => $order->isStorePickup() ? self::DEFAULT_CARRIER : $order->carrier ?? self::DEFAULT_CARRIER,
            ]);

            /** @var OrderItem $item */
            foreach ($lines as [$item, $units]) {
                $return->items()->create([
                    'order_item_id' => $item->getKey(),
                    'quantity' => $units,
                    'unopened' => in_array((int) $item->getKey(), $unopened, true),
                    'reason' => $reasons[(int) $item->getKey()] ?? null,
                    'refund_amount' => $window->lineRefund($item, $units),
                    'exchange_variant_id' => $gift['exchange'][(int) $item->getKey()] ?? null,
                ]);
            }

            /* A gift receipt serves one return (the receipt page then says so). */
            if ($gift !== null) {
                $gift['receipt']->forceFill(['used_at' => now()])->save();
            }

            return $return;
        });

        $this->keepPhotos($return, $photos);

        ReturnRequested::dispatch($return->fresh(['order', 'items.orderItem']));

        return $return;
    }

    /**
     * A gift receipt covers its own lines only, and at most the units it
     * lists (the buyer may have kept some of the order).
     *
     * @param  array<int, int>  $quantities
     * @return array<int, int>
     */
    private function withinReceipt(GiftReceipt $receipt, array $quantities): array
    {
        $allowed = collect((array) $receipt->items)
            ->mapWithKeys(fn (array $line): array => [(int) ($line['order_item_id'] ?? 0) => (int) ($line['quantity'] ?? 0)]);

        return collect($quantities)
            ->map(fn (int $units, int $itemId): int => min($units, (int) $allowed->get($itemId, 0)))
            ->all();
    }

    /** The carrier's drop-off code: “YK-48 213 907”, unique among returns. */
    public function newCode(): string
    {
        do {
            $digits = str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
            $code = 'YK-'.substr($digits, 0, 2).' '.substr($digits, 2, 3).' '.substr($digits, 5, 3);
        } while (ReturnRequest::query()->where('return_code', $code)->exists());

        return $code;
    }

    /**
     * The photos, re-encoded without their metadata (location, device),
     * on the private disk: returns/iad-2026-000046/1.jpg.
     *
     * @param  list<UploadedFile>  $photos
     */
    private function keepPhotos(ReturnRequest $return, array $photos): void
    {
        foreach (array_values($photos) as $index => $photo) {
            Storage::disk('local')->put(
                'returns/'.strtolower($return->number).'/'.($index + 1).'.jpg',
                $this->photos->encode($photo),
            );
        }
    }
}
