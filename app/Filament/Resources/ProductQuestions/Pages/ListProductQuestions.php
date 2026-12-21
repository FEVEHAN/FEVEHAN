<?php

namespace App\Filament\Resources\ProductQuestions\Pages;

use App\Enums\ReviewStatus;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Support\StatusTabs;
use App\Models\ProductQuestion;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListProductQuestions extends ListRecords
{
    protected static string $resource = ProductQuestionResource::class;

    public function getSubheading(): ?string
    {
        return __('Yanıtlanan ve yayınlanan sorular ürün sayfasında, değerlendirmelerin altında gösterilir.');
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(ProductQuestion::class, ReviewStatus::class);
    }
}
