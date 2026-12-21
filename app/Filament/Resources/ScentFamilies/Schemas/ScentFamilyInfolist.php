<?php

namespace App\Filament\Resources\ScentFamilies\Schemas;

use App\Enums\ScentFamilyKey;
use App\Filament\Support\Fields;
use App\Models\ScentFamily;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ScentFamilyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Koku'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (ScentFamily $record): string => (string) $record->translate('name', 'tr')),
                        ...Fields::otherLanguageEntries('name', __('Ad')),
                        TextEntry::make('address')->label(__('Adres'))->state(fn (ScentFamily $record): string => '/'.$record->translate('slug', 'tr').'/'),
                        TextEntry::make('notes')->label(__('Örnek Notalar'))->placeholder(__('Yok')),
                        TextEntry::make('description')->label(__('Açıklama'))->placeholder(__('Yok'))->columnSpanFull(),
                        TextEntry::make('neighbours')
                            ->label(__('Komşu Kokular'))
                            ->state(fn (ScentFamily $record): array => array_map(
                                fn (string $key): string => ScentFamilyKey::tryFrom($key)?->label() ?? $key,
                                (array) $record->neighbours,
                            ))
                            ->badge()
                            ->placeholder(__('Yok')),
                        TextEntry::make('products')->label(__('Ürün'))->state(fn (ScentFamily $record): int => $record->products()->count()),
                    ]),
            ]);
    }
}
