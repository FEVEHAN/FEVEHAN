<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\StatusTabs;
use App\Models\Review;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListReviews extends ListRecords
{
    protected static string $resource = ReviewResource::class;

    public function getSubheading(): ?string
    {
        return __('Yayınlanan değerlendirme için ödül puanı verilir, müşteriye e-posta gider. Reddedilen değerlendirmenin yazarı gerekçeyi e-postayla alır.');
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(Review::class, ReviewStatus::class);
    }
}
