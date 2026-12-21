<?php

namespace App\Models;

use App\Enums\NewsletterAudience;
use App\Enums\NewsletterStatus;
use App\Models\Concerns\Audited;
use Database\Factories\NewsletterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A newsletter written in the panel (Pazarlama › Bültenler) and sent to the
 * chosen audiences (App\Domain\Newsletter\Newsletters). Every message is a
 * notification_log row (logs), which is also where its figures come from.
 */
#[Fillable([
    'subject', 'preheader', 'heading', 'image', 'image_alt', 'body', 'product_ids', 'coupon_code', 'button_label',
    'button_url', 'locale', 'audiences', 'status', 'scheduled_at', 'started_at', 'finished_at', 'recipients_total', 'sent_by',
])]
class Newsletter extends Model
{
    /** @use HasFactory<NewsletterFactory> */
    use Audited, HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'locale' => 'tr',
        'status' => 'draft',
        'audiences' => '["confirmed"]',
        'recipients_total' => 0,
    ];

    protected function casts(): array
    {
        return [
            'product_ids' => 'array',
            'audiences' => 'array',
            'status' => NewsletterStatus::class,
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'recipients_total' => 'integer',
        ];
    }

    /** @return HasMany<NotificationLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_code', 'code');
    }

    /**
     * The chosen products still on sale, in the chosen order.
     *
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        $ids = array_map('intval', (array) $this->product_ids);

        return $ids === []
            ? new Collection
            : Product::query()->visible()->whereKey($ids)->with(['variants', 'images'])->get()
                ->sortBy(fn (Product $product): int => (int) array_search($product->getKey(), $ids, true))
                ->values();
    }

    /** @return list<NewsletterAudience> */
    public function audienceList(): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $value): ?NewsletterAudience => NewsletterAudience::tryFrom((string) $value),
            (array) $this->audiences,
        )));
    }

    public function reaches(NewsletterAudience $audience): bool
    {
        return in_array($audience, $this->audienceList(), true);
    }

    public function isDraft(): bool
    {
        return $this->status === NewsletterStatus::Draft;
    }
}
