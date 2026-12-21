<?php

namespace App\Filament\Resources\ScentNotes\Schemas;

use App\Enums\NoteTier;
use App\Filament\Support\Fields;
use App\Models\ScentNote;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ScentNoteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Nota'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (ScentNote $record): string => (string) $record->translate('name', 'tr')),
                        ...Fields::otherLanguageEntries('name', __('Ad')),
                        TextEntry::make('family')->label(__('Koku'))->state(fn (ScentNote $record): ?string => $record->scentFamily?->translate('name', 'tr'))->placeholder(__('Yok')),
                        TextEntry::make('tier')->label(__('Olağan Katmanı'))->formatStateUsing(fn (int $state): string => NoteTier::fromIndex($state)->label()),
                        TextEntry::make('lead')->label(__('Giriş Cümlesi'))->placeholder(__('Yok'))->columnSpanFull(),
                        IconEntry::make('is_published')->label(__('Yayında'))->boolean(),
                        IconEntry::make('has_page')
                            ->label(__('Uzun Sayfa'))
                            ->state(fn (ScentNote $record): bool => filled($record->getTranslations('content')['tr'] ?? null))
                            ->boolean(),
                        TextEntry::make('products')
                            ->label(__('Kullanıldığı Ürünler'))
                            ->state(fn (ScentNote $record): array => $record->products()->get(['products.id', 'products.name'])->map(fn ($product): string => (string) $product->translate('name', 'tr'))->all())
                            ->badge()
                            ->placeholder(__('Yok'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
