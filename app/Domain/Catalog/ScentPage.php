<?php

namespace App\Domain\Catalog;

use App\Enums\NoteTier;
use App\Enums\ProductType;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentNote;
use Illuminate\Support\Collection;

/**
 * One scent's page at the root (/amber-ve-sedir-kokusu/; decision 0097,
 * design-system/src/pages_services.py › scent): its best-loved format up
 * close with the notes, how the notes open over time, its other formats,
 * which format for what, which room, and scents that sit well beside it.
 *
 * The scent's products in the panel's order: the first is the one up
 * close, the rest its other formats. content (per language):
 * journey_intro, rooms [{icon, title, text}], pairs [product slugs, in
 * Turkish].
 */
final class ScentPage
{
    /** The formats compared, in the table's order. */
    private const FORMATS = [ProductType::Candle, ProductType::ReedDiffuser, ProductType::Refill, ProductType::RoomSpray, ProductType::Incense];

    /** @var Collection<int, Product> */
    private Collection $products;

    public function __construct(public readonly Scent $scent)
    {
        $this->products = $scent->products()
            ->visible()
            ->withCardData()
            ->with('notes')
            ->orderBy('id')
            ->get();
    }

    /** The format shown up close: the first in the panel's order. */
    public function featured(): ?Product
    {
        return $this->products->first();
    }

    /** @return Collection<int, Product> */
    public function formats(): Collection
    {
        return $this->products->slice(1)->values();
    }

    /** The intro above the timeline. */
    public function journeyIntro(): ?string
    {
        $text = data_get($this->scent->content, 'journey_intro');

        return filled($text) ? (string) $text : null;
    }

    /**
     * The featured product's notes as they open: top, heart, base, each with
     * when it is smelt; the last one is where the scent stays.
     *
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function journey(): array
    {
        $notes = $this->featured()?->notes ?? collect();
        $tiers = $notes->groupBy(fn (ScentNote $note): string => (string) data_get($note, 'pivot.tier', 'heart'));
        $lower = fn (string $text): string => app()->getLocale() === 'tr' ? tr_lower($text) : mb_strtolower($text);
        $steps = [];

        foreach (NoteTier::cases() as $tier) {
            if (! $tiers->has($tier->value)) {
                continue;
            }

            $names = $tiers[$tier->value]->sortBy(fn (ScentNote $note): int => (int) data_get($note, 'pivot.sort', 0))
                ->values()
                ->map(fn (ScentNote $note, int $index): string => $index === 0 ? (string) $note->name : $lower((string) $note->name))
                ->implode(', ');

            $steps[] = ['title' => $tier->label().' · '.$tier->when(), 'meta' => $names, 'state' => 'complete'];
        }

        if ($steps !== []) {
            $steps[array_key_last($steps)]['state'] = 'current';
        }

        return $steps;
    }

    /**
     * Which format for what: how long it lasts, where, and a note; one row
     * per format the scent comes in.
     *
     * @return list<list<string>>
     */
    public function comparison(): array
    {
        $rows = [];

        foreach (self::FORMATS as $type) {
            $product = $this->products->first(fn (Product $product): bool => $product->type === $type);

            if ($product === null) {
                continue;
            }

            $rows[] = [$this->formatName($type), $this->duration($product), $this->where($type), $this->note($type)];
        }

        return $rows;
    }

    /**
     * Rooms and moments, from the scent's content.
     *
     * @return list<array{icon: string, title: string, text: string}>
     */
    public function rooms(): array
    {
        return collect((array) data_get($this->scent->content, 'rooms', []))
            ->filter(fn (mixed $room): bool => is_array($room) && filled($room['title'] ?? null))
            ->map(fn (array $room): array => [
                'icon' => (string) ($room['icon'] ?? 'home'),
                'title' => (string) $room['title'],
                'text' => (string) ($room['text'] ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Scents that sit well beside it (content pairs: Turkish product slugs),
     * on sale, in the content's order.
     *
     * @return Collection<int, Product>
     */
    public function pairs(): Collection
    {
        $slugs = array_values(array_filter((array) data_get($this->scent->getTranslations('content'), 'tr.pairs', data_get($this->scent->content, 'pairs', [])), 'is_string'));

        if ($slugs === []) {
            return collect();
        }

        $products = Product::query()
            ->visible()
            ->where(fn ($query) => collect($slugs)->each(fn (string $slug) => $query->orWhere('slug->tr', $slug)))
            ->withCardData()
            ->get()
            ->keyBy(fn (Product $product): string => $product->slugFor('tr'));

        return collect($slugs)->map(fn (string $slug): ?Product => $products->get($slug))->filter()->values();
    }

    private function formatName(ProductType $type): string
    {
        return match ($type) {
            ProductType::Refill => __('Dolum'),
            default => $type->label(),
        };
    }

    /** "Yaklaşık 45 saat (220 g)", "8–10 hafta (200 ml)", "Yaklaşık 1.700 sıkım (250 ml)". */
    private function duration(Product $product): string
    {
        $variant = $product->defaultVariant();
        $size = (string) ($variant?->name ?? '');
        $time = (string) ($variant?->burn_time ?? $product->burn_time ?? '');

        if ($product->type === ProductType::RoomSpray) {
            $sprays = collect((array) $product->detail('specs', []))->firstWhere('icon', 'refresh');

            if (filled($sprays['value'] ?? null)) {
                return __(':count sıkım (:size)', ['count' => $sprays['value'], 'size' => $size]);
            }
        }

        if ($time === '') {
            return $size;
        }

        return str_contains($time, '–')
            ? __(':time (:size)', ['time' => $time, 'size' => $size])
            : __('Yaklaşık :time (:size)', ['time' => $time, 'size' => $size]);
    }

    private function where(ProductType $type): string
    {
        return match ($type) {
            ProductType::Candle => __('Salon, çalışma odası'),
            ProductType::ReedDiffuser => __('Antre, banyo, çalışma odası'),
            ProductType::Refill => __('Mevcut difüzör şişeniz'),
            ProductType::RoomSpray => __('Misafir öncesi; perde ve yastıklar'),
            default => __('Salon, balkon, meditasyon köşesi'),
        };
    }

    private function note(ProductType $type): string
    {
        return match ($type) {
            ProductType::Candle => __('Atmosfer ve ışık; gözetim ister.'),
            ProductType::ReedDiffuser => __('Sürekli ve hafif; ateş yok.'),
            ProductType::Refill => $this->refillSaving() !== null
                ? __('Yeni çubuklarla gelir; yeni şişeden :percent daha ucuz.', ['percent' => percent($this->refillSaving())])
                : __('Yeni çubuklarla gelir.'),
            ProductType::RoomSpray => __('Anında ve kısa süreli.'),
            default => __('Kısa ve yoğun; havalandırılan odada yakın.'),
        };
    }

    /** How much less the refill costs than a new diffuser of the same scent, whole percent. */
    private function refillSaving(): ?int
    {
        $refill = $this->products->first(fn (Product $product): bool => $product->type === ProductType::Refill);
        $diffuser = $this->products->first(fn (Product $product): bool => $product->type === ProductType::ReedDiffuser);

        if ($refill?->price === null || $diffuser?->price === null || $diffuser->price <= $refill->price) {
            return null;
        }

        return (int) round((1 - $refill->price / $diffuser->price) * 100);
    }
}
