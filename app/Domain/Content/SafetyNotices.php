<?php

namespace App\Domain\Content;

use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Jobs\SendSafetyNotice;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * The product safety notices (panel setting `recalls`: open, past) beyond
 * their page: the warning on the product's page and the e-mail to the
 * people who bought it. A notice names its products by id and, when only
 * some batches are affected, the days they were sold (sold_from, sold_to).
 */
final class SafetyNotices
{
    /** The notice's own key: the one it was saved with, or one made of its first title. */
    public static function id(array $notice): string
    {
        return filled($notice['id'] ?? null) ? (string) $notice['id'] : substr(sha1((string) json_encode($notice['title'] ?? '')), 0, 10);
    }

    /** @return list<array<string, mixed>> */
    public static function open(): array
    {
        return array_values(array_filter((array) data_get(Setting::get('recalls'), 'open', []), 'is_array'));
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id): ?array
    {
        return Arr::first(self::open(), fn (array $notice): bool => self::id($notice) === $id);
    }

    /**
     * The open notices about a product, or about something in its box.
     *
     * @return list<array<string, mixed>>
     */
    public static function about(Product $product): array
    {
        $open = array_filter(self::open(), fn (array $notice): bool => self::products($notice) !== []);

        return array_values(array_filter($open, fn (array $notice): bool => in_array((int) $product->getKey(), self::withSets(self::products($notice)), true)));
    }

    /** A text of a notice: one per language ({"tr": …, "en": …}) or the same in all. */
    public static function text(mixed $value, ?string $locale = null): string
    {
        return is_array($value) ? (string) ($value[$locale ?? app()->getLocale()] ?? $value['tr'] ?? reset($value)) : (string) $value;
    }

    /** "1 Mart 2026 – 31 Mart 2026", "1 Mart 2026 ve sonrası"; empty when every order counts. */
    public static function soldText(array $notice): string
    {
        [$from, $to] = [$notice['sold_from'] ?? null, $notice['sold_to'] ?? null];

        return match (true) {
            filled($from) && filled($to) => date_text($from).' – '.date_text($to),
            filled($from) => __(':date ve sonrası', ['date' => date_text($from)]),
            filled($to) => __(':date ve öncesi', ['date' => date_text($to)]),
            default => '',
        };
    }

    /**
     * The orders that brought the product to somebody: paid or on their way,
     * not cancelled, and not wholly sent back.
     *
     * @param  array<string, mixed>  $notice
     * @return Builder<Order>
     */
    public static function orders(array $notice): Builder
    {
        $products = self::withSets(self::products($notice));

        return Order::query()
            ->whereNotIn('status', [OrderStatus::PendingPayment, OrderStatus::Cancelled])
            ->whereHas('items', fn (Builder $items): Builder => $items->whereIn('product_id', $products)->whereColumn('returned_quantity', '<', 'quantity'))
            ->when($notice['sold_from'] ?? null, fn (Builder $orders, string $day): Builder => $orders->where('placed_at', '>=', Carbon::parse($day)->startOfDay()))
            ->when($notice['sold_to'] ?? null, fn (Builder $orders, string $day): Builder => $orders->where('placed_at', '<=', Carbon::parse($day)->endOfDay()));
    }

    /**
     * People who bought it, and how many of them have the e-mail already.
     *
     * @param  array<string, mixed>  $notice
     * @return array{buyers: int, sent: int}
     */
    public static function figures(array $notice): array
    {
        $keys = self::orders($notice)->pluck('email')->map(fn (string $email): string => self::eventKey($notice, $email))->unique()->values();

        return [
            'buyers' => $keys->count(),
            'sent' => $keys->chunk(500)->sum(fn ($some): int => NotificationLog::query()
                ->whereIn('event_key', $some)
                ->where('status', '!=', NotificationStatus::Failed)
                ->count()),
        ];
    }

    /** Writes to every buyer who does not have the e-mail yet; the failed ones are tried again. */
    public static function send(string $id): void
    {
        NotificationLog::query()->where('event_key', 'like', "safety-notice:{$id}:%")->where('status', NotificationStatus::Failed)->delete();
        SendSafetyNotice::dispatch($id)->afterCommit();
    }

    /** @param  array<string, mixed>  $notice */
    public static function eventKey(array $notice, string $email): string
    {
        return 'safety-notice:'.self::id($notice).':'.sha1(mb_strtolower(trim($email)));
    }

    /**
     * @param  array<string, mixed>  $notice
     * @return list<int>
     */
    public static function products(array $notice): array
    {
        return array_values(array_map('intval', (array) ($notice['products'] ?? [])));
    }

    /**
     * The products and the gift sets that hold one of them (an order names
     * only the set).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function withSets(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $slugs = Product::query()->whereKey($ids)->get(['id', 'slug'])->map(fn (Product $product): string => (string) $product->translate('slug', 'tr'))->all();
        $sets = Product::query()->where('details', 'like', '%"set_items"%')->get(['id', 'details'])
            ->filter(fn (Product $set): bool => array_intersect(array_filter((array) $set->detail('set_items', []), 'is_string'), $slugs) !== []);

        return array_values(array_unique([...$ids, ...$sets->modelKeys()]));
    }
}
