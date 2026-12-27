<?php

namespace App\Filament\Resources\ProductQuestions\Schemas;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Filament\Support\Fields;
use App\Models\ProductQuestion;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductQuestionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Soru'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('product')
                            ->label(__('Ürün'))
                            ->state(fn (ProductQuestion $record): ?string => $record->product?->translate('name', 'tr'))
                            ->url(fn (ProductQuestion $record): ?string => $record->product?->url, shouldOpenInNewTab: true),
                        TextEntry::make('author_name')->label(__('Soran')),
                        TextEntry::make('email')->label(__('E-posta'))->placeholder(__('Yok'))->copyable(),
                        TextEntry::make('created_at')->label(__('Soruldu'))->dateTime('d.m.Y H:i'),
                        TextEntry::make('locale')->label(__('Dil'))->formatStateUsing(fn (string $state): string => Fields::localeLabel($state)),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge()
                            ->formatStateUsing(fn (ReviewStatus $state): string => $state === ReviewStatus::Rejected ? __('Yayınlanmadı') : $state->label())
                            ->color(fn (ReviewStatus $state): string => ReviewsTable::statusColor($state)),
                        TextEntry::make('question')->label(__('Soru'))->columnSpanFull(),
                    ]),
                Section::make(__('Yanıt'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('answer')->hiddenLabel()->placeholder(__('Henüz yanıtlanmadı.')),
                        TextEntry::make('answered_at')->label(__('Yanıtlandı'))->dateTime('d.m.Y H:i')->placeholder(__('Yok')),
                    ]),
            ]);
    }
}
