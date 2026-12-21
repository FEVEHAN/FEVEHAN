<?php

namespace App\Domain\Content\Pages;

use App\Enums\ProductType;
use App\Models\BlogCategory;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;

/**
 * Sustainability and refills (pages_info.py › sustainability): the refill
 * of the refill programme (its size, price and saving; the best-selling
 * refill when that one is not on sale), the subscription discount
 * (config('shop.subscription')), the care articles and the support address
 * for the documents. The words are ServicePageTexts' (İçerik › Kurumsal
 * Sayfalar); the measured rates are the setting `sustainability`.
 */
class SustainabilityPage implements ContentPage
{
    /** The setting of the rates: {packaging, recycled}, whole percent; null: not claimed. */
    public const SETTING = 'sustainability';

    /** @var array{packaging: ?int, recycled: ?int} */
    public const DEFAULTS = ['packaging' => 68, 'recycled' => 100];

    public function __construct(private RefillProgramPage $program) {}

    /**
     * @return array{refill: ?Product, refillsUrl: string, careLink: array{0: string, 1: string}, email: string, tokens: array<string, ?string>}
     */
    public function data(Request $request): array
    {
        $program = $this->program->data($request);
        $refill = $program['refill'] ?? Product::query()
            ->visible()
            ->withCardData()
            ->ofType(ProductType::Refill)
            ->with('category')
            ->orderByDesc('is_subscribable')
            ->orderByDesc('sales_90d')
            ->first();
        $care = BlogCategory::findBySlug('bakim', 'tr');

        return [
            'refill' => $refill,
            'refillsUrl' => $refill?->category?->url ?? route('refill-program'),
            'careLink' => $care ? [__('Bakım Yazıları'), route('blog', $care)] : [__('Bakım Rehberi'), route('care-hub')],
            'email' => (string) config('shop.company.email'),
            'tokens' => [
                ...self::rates(),
                'saving' => $program['saving'] > 0 ? percent($program['saving']) : null,
                'size' => $refill?->price ? $refill->size_label : null,
                'price' => $refill?->price ? money($refill->price) : null,
                'percent' => percent((int) config('shop.subscription.discount')),
            ],
        ];
    }

    /**
     * The rates as the pages write them; null: not claimed, the lines with
     * it are left out.
     *
     * @return array{packaging: ?string, recycled: ?string}
     */
    public static function rates(): array
    {
        return array_map(fn (?int $rate): ?string => $rate === null ? null : percent($rate), self::stored());
    }

    /** @return array{packaging: ?int, recycled: ?int} */
    public static function stored(): array
    {
        $stored = Setting::get(self::SETTING);
        $rates = is_array($stored) ? $stored + self::DEFAULTS : self::DEFAULTS;

        return [
            'packaging' => filled($rates['packaging']) ? (int) $rates['packaging'] : null,
            'recycled' => filled($rates['recycled']) ? (int) $rates['recycled'] : null,
        ];
    }
}
