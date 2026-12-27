<?php

namespace App\Filament\Resources\MarketplaceListings\Schemas;

use App\Filament\Resources\MarketplaceListings\MarketplaceListingResource;
use App\Filament\Resources\Shared\Display;
use App\Models\ProductVariant;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MarketplaceListingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Pazaryeri Ürünü'))
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('channel')
                        ->label(__('Pazaryeri'))
                        ->options((array) config('marketplace.channels'))
                        ->required()
                        ->native(false),
                    Select::make('product_variant_id')
                        ->label(__('Ürün Boyutu'))
                        ->required()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => ProductVariant::query()
                            ->with('product')
                            ->where(fn ($query) => $query->where('sku', 'like', "%{$search}%")
                                ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%")))
                            ->orderBy('id')
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->getKey() => MarketplaceListingResource::variantLabel($variant)])
                            ->all())
                        ->getOptionLabelUsing(fn (mixed $value): string => MarketplaceListingResource::variantLabel(ProductVariant::query()->with('product')->find($value))),
                    TextInput::make('external_sku')
                        ->label(__('Barkod / Satıcı Kodu'))
                        ->helperText(__('Pazaryerinin bu ürünü tanıdığı kod.'))
                        ->required()
                        ->maxLength(100),
                    TextInput::make('stock_buffer')
                        ->label(__('Ayrılan Stok'))
                        ->helperText(__('Mağazanın kendi satışı için pazaryerine bildirilmeyen adet.'))
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->default(0)
                        ->required(),
                    TextInput::make('price_override')
                        ->label(__('Pazaryeri Fiyatı'))
                        ->helperText(__('Boşsa mağazadaki fiyat gönderilir.'))
                        ->numeric()
                        ->minValue(0)
                        ->suffix('TL')
                        ->formatStateUsing(fn (mixed $state): ?float => Display::toLira($state))
                        ->dehydrateStateUsing(fn (mixed $state): ?int => Display::toKurus($state)),
                    Toggle::make('is_active')
                        ->label(__('Eşitlensin.'))
                        ->default(true),
                ]),
        ]);
    }
}
