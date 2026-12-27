<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Content\EditorText;
use App\Domain\Media\ImageVariants;
use App\Enums\Availability;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Support\Fields;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class ProductInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('Ürün'))
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (Product $record): string => (string) $record->translate('name', 'tr')),
                                ...Fields::otherLanguageEntries('name', __('Ad')),
                                TextEntry::make('kind_label')->label(__('Tür')),
                                TextEntry::make('category')->label(__('Kategori'))->state(fn (Product $record): ?string => $record->category?->translate('name', 'tr'))->placeholder(__('Yok')),
                                TextEntry::make('scent')->label(__('Koku Koleksiyonu'))->state(fn (Product $record): ?string => $record->scent?->translate('name', 'tr'))->placeholder(__('Yok')),
                                TextEntry::make('scentFamily')->label(__('Koku'))->state(fn (Product $record): ?string => $record->scentFamily?->translate('name', 'tr'))->placeholder(__('Yok')),
                                TextEntry::make('notes_summary')->label(__('Nota Özeti'))->placeholder(__('Yok'))->columnSpanFull(),
                                TextEntry::make('summary')->label(__('Kısa Özet'))->state(fn (Product $record): string => EditorText::plain($record->summary))->placeholder(__('Yok'))->columnSpanFull(),
                                TextEntry::make('address')
                                    ->label(__('Mağazadaki Adresi'))
                                    ->state(fn (Product $record): string => $record->url)
                                    ->url(fn (Product $record): string => $record->url, shouldOpenInNewTab: true)
                                    ->copyable()
                                    ->columnSpanFull(),
                            ]),
                        Section::make(__('Durum'))
                            ->columnSpan(1)
                            ->schema([
                                TextEntry::make('status')
                                    ->label(__('Durum'))
                                    ->badge()
                                    ->color(fn (ProductStatus $state): string => match ($state) {
                                        ProductStatus::Active => 'success',
                                        ProductStatus::Draft => 'warning',
                                        ProductStatus::Archived => 'gray',
                                    }),
                                TextEntry::make('availability')
                                    ->label(__('Satış Durumu'))
                                    ->badge()
                                    ->color(fn (Availability $state): string => $state === Availability::Discontinued ? 'gray' : (string) $state->getColor()),
                                TextEntry::make('available_at')->label(__('Tarih'))->date('d.m.Y')->placeholder(__('Yok')),
                                TextEntry::make('published_at')->label(__('Yayın Zamanı'))->dateTime('d.m.Y H:i')->placeholder(__('Yayında değil')),
                                TextEntry::make('price')->label(__('Fiyat'))->state(fn (Product $record): ?string => $record->price !== null ? money($record->price) : null)->placeholder(__('Yok')),
                                TextEntry::make('stock')->label(__('Stok'))->state(fn (Product $record): ?int => ProductsTable::stockTotal($record))->placeholder(__('Sayılmıyor'))->badge()->color(fn (Product $record): string => ProductsTable::stockColor($record)),
                                TextEntry::make('rating')
                                    ->label(__('Puan'))
                                    ->state(fn (Product $record): ?string => $record->rating_count > 0
                                        ? __(':rating / 5 · :count değerlendirme', ['rating' => number_format((float) $record->rating_avg, 1, ',', ''), 'count' => $record->rating_count])
                                        : null)
                                    ->placeholder(__('Değerlendirme yok')),
                                TextEntry::make('sales_90d')->label(__('Son 90 Gün Satış'))->numeric(),
                            ]),
                    ]),
                Section::make(__('Boylar'))
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('variants')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('Boy')),
                                TableColumn::make(__('Stok Kodu (SKU)')),
                                TableColumn::make(__('Fiyat')),
                                TableColumn::make(__('Stok')),
                            ])
                            ->schema([
                                TextEntry::make('label')->label(__('Boy'))->state(fn (ProductVariant $record): string => $record->label.($record->is_default ? ' · '.__('Varsayılan') : '')),
                                TextEntry::make('sku')->label(__('Stok Kodu (SKU)'))->fontFamily(FontFamily::Mono)->copyable(),
                                TextEntry::make('price')->label(__('Fiyat'))->state(fn (ProductVariant $record): string => money($record->price)),
                                TextEntry::make('stock')->label(__('Stok'))
                                    ->placeholder(__('Sayılmıyor'))
                                    ->badge()
                                    ->color(fn (ProductVariant $record): string => match (true) {
                                        $record->stock === null => 'gray',
                                        $record->is_sold_out => 'danger',
                                        $record->is_low_stock => 'warning',
                                        default => 'success',
                                    }),
                            ]),
                    ]),
                Section::make(__('Görseller'))
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        ImageEntry::make('gallery')
                            ->hiddenLabel()
                            ->state(fn (Product $record): array => $record->images
                                ->map(fn ($image): ?string => ImageVariants::previewUrl($image->path, 240))
                                ->filter()
                                ->values()
                                ->all())
                            ->imageHeight(160)
                            ->placeholder(__('Görsel yok')),
                    ]),
            ]);
    }
}
