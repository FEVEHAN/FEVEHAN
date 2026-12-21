<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\LoadsProductsBySlug;
use App\Domain\Content\ServicePages\ServicePage;
use App\Models\Product;
use App\Models\ScentFamily;
use App\View\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Choosing guide (design-system/src/pages_services.py › selection_guide;
 * decision 0097): four numbered questions that end in a product: where
 * (rooms, each with a suggestion), which format, which family (the family
 * tiles with their product counts), how strong (meters with an example);
 * the size table; the discovery set closes. Its words and the suggested
 * products are edited in İçerik › Sayfalar.
 */
class SelectionGuidePage implements ContentPage
{
    use LoadsProductsBySlug;

    public function __construct(private readonly Storefront $storefront) {}

    /**
     * @return array{content: ServicePage, rooms: list<array{icon: string, room: string, size: string, format: string, families: string, product: ?Product}>, formats: list<array{title: string, eyebrow: string, value: string, unit: string, items: list<string>}>, strengths: list<array{level: int, text: string, product: ?Product}>, families: Collection<int, ScentFamily>, familyUrls: array<int, string>}
     */
    public function data(Request $request): array
    {
        $discovery = DiscoveryProgramPage::terms();
        $content = ServicePage::of('selection-guide', null, [
            'days' => number_text($discovery['days']),
            'amount' => money($discovery['off'], false),
        ]);
        $rooms = $content->rows('rooms');
        $strengths = $content->rows('strengths');
        $slugs = array_values(array_filter(array_unique([...array_column($rooms, 5), ...array_column($strengths, 2)])));
        $products = $this->productsBySlug($slugs)->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));
        $families = $this->storefront->families();

        return [
            'content' => $content,
            'rooms' => array_map(fn (array $room): array => [
                'icon' => $room[0],
                'room' => $room[1],
                'size' => $room[2],
                'format' => $room[3],
                'families' => $room[4],
                'product' => $products->get($room[5]),
            ], $rooms),
            'formats' => array_map(fn (array $format): array => [
                'title' => $format[0],
                'eyebrow' => $format[1],
                'value' => $format[2],
                'unit' => $format[3],
                'items' => array_values(array_filter(array_map(trim(...), explode("\n", $format[4])))),
            ], $content->rows('formats')),
            'strengths' => array_map(fn (array $strength): array => [
                'level' => (int) $strength[1],
                'text' => $strength[0],
                'product' => $products->get($strength[2]),
            ], $strengths),
            'families' => $families,
            'familyUrls' => $families->mapWithKeys(fn (ScentFamily $family): array => [$family->getKey() => $this->storefront->familyUrl($family)])->all(),
        ];
    }
}
