<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** Product list order (pages_shop.SORTS); the value is the ?sort= parameter. */
enum SortOption: string implements HasLabel
{
    use HasLabelOptions;

    case Featured = 'featured';
    case BestSelling = 'best_selling';
    case Newest = 'newest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case RatingDesc = 'rating_desc';

    public function label(): string
    {
        return match ($this) {
            self::Featured => __('Önerilen'),
            self::BestSelling => __('Çok Satanlar'),
            self::Newest => __('Yeni Gelenler'),
            self::PriceAsc => __('Fiyat: Düşükten Yükseğe'),
            self::PriceDesc => __('Fiyat: Yüksekten Düşüğe'),
            self::RatingDesc => __('En Yüksek Puan'),
        };
    }
}
