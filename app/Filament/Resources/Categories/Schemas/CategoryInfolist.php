<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Support\Fields;
use App\Models\Category;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Kategori'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (Category $record): string => (string) $record->translate('name', 'tr')),
                        ...Fields::otherLanguageEntries('name', __('Ad')),
                        TextEntry::make('parent')->label(__('Üst Kategori'))->state(fn (Category $record): ?string => $record->parent?->translate('name', 'tr'))->placeholder(__('Yok (ana kategori)')),
                        TextEntry::make('products')->label(__('Ürün'))->state(fn (Category $record): int => $record->products()->count()),
                        IconEntry::make('is_active')->label(__('Mağazada görünür'))->boolean(),
                        TextEntry::make('address')
                            ->label(__('Mağazadaki Adresi'))
                            ->state(fn (Category $record): string => $record->url)
                            ->url(fn (Category $record): string => $record->url, shouldOpenInNewTab: true),
                        TextEntry::make('lead')->label(__('Giriş Cümlesi'))->placeholder(__('Yok'))->columnSpanFull(),
                        TextEntry::make('guide_title')
                            ->label(__('Rehber'))
                            ->state(fn (Category $record): ?string => data_get($record->getTranslations('guide'), 'tr.title'))
                            ->placeholder(__('Rehber yok')),
                        TextEntry::make('faq_count')
                            ->label(__('Sık Sorulan Sorular'))
                            ->state(fn (Category $record): int => count((array) data_get($record->getTranslations('faq'), 'tr', []))),
                    ]),
            ]);
    }
}
