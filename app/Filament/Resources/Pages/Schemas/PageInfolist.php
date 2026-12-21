<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Support\Fields;
use App\Models\Page;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PageInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Sayfa'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('title_tr')->label(__('Başlık (Türkçe)'))->state(fn (Page $record): string => (string) $record->translate('title', 'tr')),
                        ...Fields::otherLanguageEntries('title', __('Başlık')),
                        TextEntry::make('version')->label(__('Sürüm'))->placeholder(__('Yok')),
                        TextEntry::make('effective_at')->label(__('Yürürlük Tarihi'))->date('d.m.Y')->placeholder(__('Yok')),
                        IconEntry::make('is_published')->label(__('Yayında'))->boolean(),
                        TextEntry::make('anchors')
                            ->label(__('Başlık Çapaları'))
                            ->state(fn (Page $record): string => PageForm::anchors($record->translate('body', 'tr')))
                            ->placeholder(__('Yok'))
                            ->extraAttributes(['class' => 'whitespace-pre-line'])
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Sürüm Geçmişi'))
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('history')
                            ->hiddenLabel()
                            ->state(fn (Page $record): array => array_reverse((array) $record->history))
                            ->table([
                                TableColumn::make(__('Sürüm')),
                                TableColumn::make(__('Tarih')),
                                TableColumn::make(__('Not')),
                            ])
                            ->schema([
                                TextEntry::make('version')->label(__('Sürüm')),
                                TextEntry::make('date')->label(__('Tarih'))->formatStateUsing(fn (mixed $state): ?string => is_array($state) ? ($state['tr'] ?? null) : $state),
                                TextEntry::make('note')->label(__('Not'))->formatStateUsing(fn (mixed $state): ?string => is_array($state) ? ($state['tr'] ?? null) : $state),
                            ])
                            ->placeholder(__('Geçmiş yok.')),
                    ]),
            ]);
    }
}
