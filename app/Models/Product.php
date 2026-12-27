<?php

namespace App\Models;

use App\Domain\Content\EditorText;
use App\Domain\Content\HtmlSanitizer;
use App\Enums\Availability;
use App\Enums\ProductBadge;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\ReviewStatus;
use App\Enums\SortOption;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasRootSlug;
use App\Models\Concerns\HasTranslations;
use App\Support\Format;
use App\Support\Localization\HasRootPath;
use App\Support\Localization\Locales;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * A product: one scent in one format (Amber ve Sedir Kokulu Mum); its
 * sizes are variants. Lives at /<slug>/ (decision 0058). Card and page
 * read the contract accessors: url, kind_label, size_label, price,
 * compare_at_price, is_sold_out, is_new, badge_label.
 *
 * summary and description hold the panel's rich text (HTML): the page
 * shows summary_html and description_html, everything that wants words
 * only (meta description, structured data, feeds) reads summary_text and
 * description_paragraphs.
 *
 * details (translatable) holds the page sections: specs [{icon, label,
 * value}], care [lines], warning, allergens, allergens_note, rooms_text,
 * notes [{tier, label, value}] and safety (candle|liquid|diffuser).
 */
#[Fillable([
    'category_id', 'scent_id', 'scent_family_id', 'type', 'product_type_id', 'kind_name', 'name', 'slug', 'notes_summary', 'summary',
    'description', 'details', 'status', 'availability', 'available_at', 'badge', 'burn_time', 'intensity', 'warmth',
    'spread', 'rooms', 'occasions', 'shape', 'tone', 'alt_tone', 'video', 'rating_avg', 'rating_count', 'sales_90d', 'is_subscribable',
    'is_personalizable', 'max_installments', 'sort', 'published_at', 'seo_title', 'seo_description',
])]
class Product extends Model implements HasRootPath
{
    /** @use HasFactory<ProductFactory> */
    use Audited, HasFactory, HasRootSlug, HasTranslations, Searchable, SoftDeletes;

    /** Days a product counts as new after publishing. */
    public const NEW_DAYS = 30;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'active',
        'availability' => 'available',
        'rating_count' => 0,
        'sales_90d' => 0,
        'is_subscribable' => false,
        'is_personalizable' => false,
        'sort' => 0,
    ];

    /** @var array<int, string> */
    protected array $translatable = [
        'kind_name', 'name', 'slug', 'notes_summary', 'summary', 'description', 'details', 'burn_time',
        'seo_title', 'seo_description',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            $product->syncType();
            $product->search_text = $product->buildSearchText();
        });

        // A size that is subscribed to cannot be erased for good (the subscription would lose it).
        static::forceDeleting(fn (Product $product): bool => ! $product->variants()
            ->whereIn('id', Subscription::query()->select('product_variant_id'))
            ->exists());
    }

    /** The chosen type decides the behaviour; a bare behaviour takes its own type. */
    private function syncType(): void
    {
        $id = $this->attributes['product_type_id'] ?? null;
        $behavior = $this->isDirty('product_type_id') ? ProductTypeOption::behaviorOf($id) : null;

        if ($behavior !== null) {
            $this->setAttribute('type', $behavior);
        } elseif ($this->isDirty('type') && $this->type instanceof ProductType && ProductTypeOption::behaviorOf($id) !== $this->type->value) {
            $this->setAttribute('product_type_id', ProductTypeOption::builtinId($this->type->value));
        }
    }

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'availability' => Availability::class,
            'badge' => ProductBadge::class,
            'available_at' => 'date',
            'published_at' => 'datetime',
            'rooms' => 'array',
            'video' => 'array',
            'occasions' => 'array',
            'rating_avg' => 'float',
            'rating_count' => 'integer',
            'sales_90d' => 'integer',
            'intensity' => 'integer',
            'warmth' => 'integer',
            'spread' => 'integer',
            'is_subscribable' => 'boolean',
            'max_installments' => 'integer',
            'is_personalizable' => 'boolean',
        ];
    }

    public function rootPath(string $locale): string
    {
        return $this->slugFor($locale);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Scent, $this> */
    public function scent(): BelongsTo
    {
        return $this->belongsTo(Scent::class);
    }

    /** @return BelongsTo<ScentFamily, $this> */
    public function scentFamily(): BelongsTo
    {
        return $this->belongsTo(ScentFamily::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort')->orderBy('id');
    }

    /** @return BelongsToMany<ScentNote, $this> */
    public function notes(): BelongsToMany
    {
        return $this->belongsToMany(ScentNote::class, 'product_scent_note')
            ->withPivot(['tier', 'sort'])
            ->orderByPivot('sort');
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasMany<Review, $this> */
    public function publishedReviews(): HasMany
    {
        return $this->hasMany(Review::class)
            ->where('status', ReviewStatus::Published)
            ->latest('published_at');
    }

    /** @return HasMany<ProductQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    /** @return HasMany<StockAlert, $this> */
    public function stockAlerts(): HasMany
    {
        return $this->hasMany(StockAlert::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<ProductView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(ProductView::class);
    }

    /** The size a card shows and the cart adds by default. */
    public function defaultVariant(): ?ProductVariant
    {
        return $this->variants->firstWhere('is_default', true) ?? $this->variants->first();
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('product', $this));
    }

    /** The product's kind on the card: "Kokulu Mum", "Oda Kokusu". */
    protected function kindLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->kind_name ?: ProductTypeOption::nameOf($this->attributes['product_type_id'] ?? null) ?: $this->type->label());
    }

    /** The default size: "220 g", "250 ml", "5 × 30 g mum". */
    protected function sizeLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->defaultVariant()?->name);
    }

    /** Price of the default size, kuruş. */
    protected function price(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->defaultVariant()?->price);
    }

    /** Price before the discount (the lowest of the 10 days before it), kuruş. */
    protected function compareAtPrice(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->defaultVariant()?->compare_at_price);
    }

    /** Lowest price over every size, kuruş ("590 TL’den başlayan"). */
    protected function priceFrom(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->variants->min('price'));
    }

    /** Whole percent off the default size, rounded (data.py: %16 for 1.250 → 1.050). */
    protected function discountPercent(): Attribute
    {
        return Attribute::get(function (): ?int {
            $price = $this->price;
            $compare = $this->compare_at_price;

            if ($price === null || $compare === null || $compare <= $price) {
                return null;
            }

            return (int) round(($compare - $price) / $compare * 100);
        });
    }

    /** On sale but every size is out of stock. */
    protected function isSoldOut(): Attribute
    {
        return Attribute::get(fn (): bool => $this->availability === Availability::Available
            && $this->variants->isNotEmpty()
            && $this->variants->every(fn (ProductVariant $variant): bool => $variant->is_sold_out));
    }

    protected function isNew(): Attribute
    {
        return Attribute::get(fn (): bool => $this->badge === ProductBadge::New
            || ($this->published_at !== null && $this->published_at->greaterThan(now()->subDays(self::NEW_DAYS))));
    }

    /** Can go in the cart now (on sale or pre-order, published, a size in stock). */
    protected function isPurchasable(): Attribute
    {
        return Attribute::get(fn (): bool => $this->status === ProductStatus::Active
            && $this->availability->isPurchasable()
            && ! $this->is_sold_out);
    }

    /**
     * The one badge a card carries (ui.product_card): sold out, then the
     * launch state, then the discount, then the editorial badge.
     *
     * @return array{label: string, variant: string}|null
     */
    protected function badgeLabel(): Attribute
    {
        return Attribute::get(function (): ?array {
            if ($this->is_sold_out) {
                return ['label' => __('Tükendi'), 'variant' => 'outline'];
            }

            if ($this->availability === Availability::Preorder) {
                return ['label' => __('Ön Sipariş'), 'variant' => 'accent'];
            }

            if ($this->availability === Availability::Upcoming) {
                return ['label' => __('Yakında'), 'variant' => 'outline'];
            }

            if ($this->discount_percent !== null) {
                return ['label' => __(':percent İndirim', ['percent' => Format::percent($this->discount_percent)]), 'variant' => 'accent'];
            }

            if ($this->badge !== null) {
                return ['label' => $this->badge->label(), 'variant' => $this->badge->variant()];
            }

            return null;
        });
    }

    /** The words of the description, block by block, without markup. */
    protected function descriptionParagraphs(): Attribute
    {
        return Attribute::get(fn (): array => EditorText::lines($this->description));
    }

    /** The description as the page shows it: the editor's text, cleaned. */
    protected function descriptionHtml(): Attribute
    {
        return Attribute::get(fn (): HtmlString => app(HtmlSanitizer::class)->html(EditorText::html($this->description)));
    }

    /** The summary as the page shows it: the editor's text, cleaned. */
    protected function summaryHtml(): Attribute
    {
        return Attribute::get(fn (): HtmlString => app(HtmlSanitizer::class)->html(EditorText::html($this->summary)));
    }

    /** The words of the summary in one line: meta description, structured data. */
    protected function summaryText(): Attribute
    {
        return Attribute::get(fn (): string => EditorText::plain($this->summary));
    }

    /** An event ticket's day and hour (details.event.starts_at, the shop's time zone); null for other products. */
    public function eventStartsAt(): ?Carbon
    {
        $at = $this->eventDetail('starts_at');

        return filled($at) ? Carbon::parse($at, config('app.timezone')) : null;
    }

    /** Where the event is (details.event.place). */
    public function eventPlace(): ?string
    {
        $place = $this->eventDetail('place');

        return filled($place) ? (string) $place : null;
    }

    /** An event field in the page's language, else in any language that has it (the day is the same in both). */
    private function eventDetail(string $key): mixed
    {
        $own = $this->detail('event.'.$key);

        if (filled($own)) {
            return $own;
        }

        foreach ($this->getTranslations('details') as $details) {
            if (filled(data_get($details, 'event.'.$key))) {
                return data_get($details, 'event.'.$key);
            }
        }

        return null;
    }

    /** The event is over (a ticket for it can no longer be bought). */
    public function eventHasPassed(): bool
    {
        return $this->eventStartsAt()?->isPast() ?? false;
    }

    /** One section of details in the page's language: $product->detail('care'). */
    public function detail(string $key, mixed $default = null): mixed
    {
        return data_get($this->details, $key, $default);
    }

    /** @param  Builder<Product>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /** Active and past its publishing time. @param  Builder<Product>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', ProductStatus::Active)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /** In lists: published and not discontinued (its page stays). @param  Builder<Product>  $query */
    public function scopeVisible(Builder $query): void
    {
        $query->published()->where('availability', '!=', Availability::Discontinued);
    }

    /** @param  Builder<Product>  $query */
    public function scopeOfType(Builder $query, ProductType|string ...$types): void
    {
        $query->whereIn('type', array_map(fn ($type) => $type instanceof ProductType ? $type->value : $type, $types));
    }

    /** A category with its subcategories. @param  Builder<Product>  $query */
    public function scopeInCategory(Builder $query, Category $category): void
    {
        $query->whereIn('category_id', $category->children()->pluck('id')->push($category->id));
    }

    /** @param  Builder<Product>  $query */
    public function scopeWithCardData(Builder $query): void
    {
        $query->with(['variants', 'images', 'category']);
    }

    /** List order (?sort=). Prices are the default size's. @param  Builder<Product>  $query */
    public function scopeSorted(Builder $query, SortOption $sort): void
    {
        $defaultPrice = ProductVariant::query()
            ->select('price')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->orderByDesc('is_default')
            ->orderBy('sort')
            ->limit(1);

        match ($sort) {
            SortOption::Featured => $query->orderBy('sort')->orderByDesc('sales_90d'),
            SortOption::BestSelling => $query->orderByDesc('sales_90d')->orderByDesc('rating_count'),
            SortOption::Newest => $query->orderByDesc('published_at'),
            SortOption::PriceAsc => $query->orderBy($defaultPrice),
            SortOption::PriceDesc => $query->orderByDesc($defaultPrice),
            SortOption::RatingDesc => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
        };

        $query->orderBy('products.id');
    }

    /**
     * Scout (database engine): the keys are the columns searched with
     * LIKE. search_text is kept on save: both languages' names, the
     * notes, the kind and the category, in Turkish lower case and
     * ASCII-folded ("yeşil incir yesil incir"), so "sedir", "Sedir" and
     * "cedar" all match. Lower the query with tr_lower() before searching.
     *
     * @return array<string, string>
     */
    public function toSearchableArray(): array
    {
        return [
            'search_text' => (string) ($this->search_text ?? $this->buildSearchText()),
        ];
    }

    public function buildSearchText(): string
    {
        $parts = [];

        foreach (['name', 'notes_summary', 'kind_name'] as $key) {
            foreach ($this->getTranslations($key) as $value) {
                $parts[] = is_string($value) ? $value : '';
            }
        }

        if ($this->type instanceof ProductType) {
            foreach (Locales::known() as $locale) {
                $parts[] = $this->type->label($locale);
                $parts[] = (string) ProductTypeOption::nameOf($this->attributes['product_type_id'] ?? null, $locale);
            }
        }

        $category = $this->category_id !== null ? Category::query()->find($this->category_id) : null;

        foreach ($category?->getTranslations('name') ?? [] as $value) {
            $parts[] = (string) $value;
        }

        $text = Format::lower(implode(' ', array_filter(array_unique($parts))));
        $ascii = Str::ascii($text);

        return trim($text.($ascii !== $text ? ' '.$ascii : ''));
    }

    /** The gallery's video, or null: addresses of the film, its still and its captions. @return array{src: string, poster: string|null, captions: string|null}|null */
    public function playableVideo(): ?array
    {
        $video = (array) $this->video;

        if (blank($video['src'] ?? null)) {
            return null;
        }

        $url = fn (string $key): ?string => filled($video[$key] ?? null) ? Storage::disk('public')->url($video[$key]) : null;

        return ['src' => (string) $url('src'), 'poster' => $url('poster'), 'captions' => $url('captions')];
    }
}
