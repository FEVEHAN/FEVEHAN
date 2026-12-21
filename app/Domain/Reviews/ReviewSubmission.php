<?php

namespace App\Domain\Reviews;

use App\Enums\ReviewStatus;
use App\Events\ReviewSubmitted;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Support\Format;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Saves the reviews of one order (pages_account.review_write, decision
 * 0102; 50-loyalty.md § 6a): one per product of the order (order_id +
 * product_id), written or edited; every save waits for moderation again
 * (status pending) and sends ReviewSubmitted. Photos are re-encoded
 * without their metadata (PhotoEncoder) onto the public disk; new photos
 * replace a review's old ones. The name shown is “Elif D.”, or the
 * initials alone (“E. D.”) when the customer asks.
 */
class ReviewSubmission
{
    public function __construct(private readonly PhotoEncoder $photos, private readonly VideoCleaner $videos) {}

    /**
     * @param  array<int, array{rating: int, body?: string|null, photos?: list<UploadedFile>, video?: UploadedFile|null}>  $entries  order item id => entry
     * @return Collection<int, Review>
     */
    public function submit(Order $order, array $entries, ?int $deliveryRating = null, ?int $packagingRating = null, bool $initialsOnly = false): Collection
    {
        $order->loadMissing(['items.product', 'items.variant', 'user', 'reviews']);
        $author = $this->author($order, $initialsOnly);
        $saved = collect();

        foreach ($order->items as $item) {
            $entry = $entries[(int) $item->getKey()] ?? null;

            if ($entry === null || $item->product === null) {
                continue;
            }

            $paths = $this->storePhotos($order, $item, $entry['photos'] ?? []);
            $video = $this->storeVideo($order, $item, $entry['video'] ?? null);

            $review = DB::transaction(function () use ($order, $item, $entry, $paths, $video, $author, $deliveryRating, $packagingRating): Review {
                $review = $order->reviews->first(fn (Review $review): bool => (int) $review->product_id === (int) $item->product_id)
                    ?? new Review(['order_id' => $order->getKey(), 'product_id' => $item->product_id]);

                $old = $paths !== [] ? (array) ($review->photos ?? []) : [];

                if ($video !== null && filled($review->video)) {
                    $old[] = $review->video;
                }

                $review->fill([
                    'user_id' => $order->user_id,
                    'product_variant_id' => $item->product_variant_id,
                    'variant_name' => $item->getTranslations('variant_name'),
                    'rating' => (int) $entry['rating'],
                    'delivery_rating' => $deliveryRating,
                    'packaging_rating' => $packagingRating,
                    'body' => filled($entry['body'] ?? null) ? trim((string) $entry['body']) : '',
                    'photos' => $paths !== [] ? $paths : $review->photos,
                    'video' => $video ?? $review->video,
                    'status' => ReviewStatus::Pending,
                    'reject_reason' => null,
                    'author_name' => $author,
                    'is_verified' => true,
                    'locale' => app()->getLocale(),
                ])->save();

                $this->deleteOwnPhotos($old);

                return $review;
            });

            $saved->push($review);
        }

        foreach ($saved as $review) {
            ReviewSubmitted::dispatch($review);
        }

        return $saved;
    }

    /** “Elif D.”, or “E. D.” with initials only. */
    public function author(Order $order, bool $initialsOnly): string
    {
        $first = (string) ($order->user?->first_name ?? $order->shipping_address['first_name'] ?? '');
        $last = $order->user?->last_name ?? $order->shipping_address['last_name'] ?? null;

        if ($initialsOnly) {
            return trim(mb_substr(trim($first), 0, 1).'. '.(filled($last) ? mb_substr(trim((string) $last), 0, 1).'.' : ''));
        }

        return Format::shortName($first, $last);
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<string>
     */
    private function storePhotos(Order $order, OrderItem $item, array $files): array
    {
        $paths = [];

        foreach (array_slice(array_values($files), 0, PhotoEncoder::MAX_FILES) as $file) {
            $path = 'reviews/'.strtolower($order->number).'/'.$item->product_id.'-'.bin2hex(random_bytes(6)).'.jpg';
            Storage::disk('public')->put($path, $this->photos->encode($file));
            $paths[] = $path;
        }

        return $paths;
    }

    /** The video without its place, device and dates (VideoCleaner). */
    private function storeVideo(Order $order, OrderItem $item, ?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }

        $this->videos->clean($file);
        $name = $item->product_id.'-'.bin2hex(random_bytes(6)).($file->getMimeType() === 'video/quicktime' ? '.mov' : '.mp4');

        return $file->storeAs('reviews/'.strtolower($order->number), $name, 'public') ?: null;
    }

    /**
     * Removes photos this flow stored (reviews/…) once new ones replace them.
     *
     * @param  array<int, string>  $paths
     */
    private function deleteOwnPhotos(array $paths): void
    {
        $own = array_values(array_filter($paths, fn (mixed $path): bool => is_string($path) && str_starts_with($path, 'reviews/')));

        if ($own !== []) {
            Storage::disk('public')->delete($own);
        }
    }
}
