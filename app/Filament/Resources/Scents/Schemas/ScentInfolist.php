<?php

namespace App\Filament\Resources\Scents\Schemas;

use App\Filament\Support\Fields;
use App\Models\Scent;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ScentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Koku Koleksiyonu'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (Scent $record): string => (string) $record->translate('name', 'tr')),
                        ...Fields::otherLanguageEntries('name', __('Ad')),
                        TextEntry::make('family')->label(__('Koku'))->state(fn (Scent $record): ?string => $record->scentFamily?->translate('name', 'tr'))->placeholder(__('Yok')),
                        IconEntry::make('is_active')->label(__('Sayfası yayında'))->boolean(),
                        TextEntry::make('lead')->label(__('Giriş Cümlesi'))->placeholder(__('Yok'))->columnSpanFull(),
                    ]),
                Section::make(__('Bu Koleksiyonun Ürünleri'))
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('products')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('Ürün')),
                                TableColumn::make(__('Tür')),
                                TableColumn::make(__('Durum')),
                            ])
                            ->schema([
                                TextEntry::make('name')->label(__('Ürün'))->state(fn ($record): string => (string) $record->translate('name', 'tr')),
                                TextEntry::make('kind_label')->label(__('Tür')),
                                TextEntry::make('status')->label(__('Durum'))->badge(),
                            ])
                            ->placeholder(__('Bu koleksiyonun ürünü yok.')),
                    ]),
            ]);
    }
}
