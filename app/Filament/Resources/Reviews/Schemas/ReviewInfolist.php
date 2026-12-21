<?php

namespace App\Filament\Resources\Reviews\Schemas;

use App\Domain\Media\ImageVariants;
use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Models\Review;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReviewInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Değerlendirme'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('product')
                            ->label(__('Ürün'))
                            ->state(fn (Review $record): ?string => $record->product?->translate('name', 'tr'))
                            ->url(fn (Review $record): ?string => $record->product?->url, shouldOpenInNewTab: true),
                        TextEntry::make('variant_name')->label(__('Boy'))->placeholder(__('Yok')),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge()
                            ->formatStateUsing(fn (ReviewStatus $state): string => $state->label())
                            ->color(fn (ReviewStatus $state): string => ReviewsTable::statusColor($state)),
                        TextEntry::make('rating')->label(__('Puan'))->formatStateUsing(fn (int $state): string => $state.' / 5'),
                        TextEntry::make('delivery_rating')->label(__('Teslimat'))->placeholder(__('Yok')),
                        TextEntry::make('packaging_rating')->label(__('Paketleme'))->placeholder(__('Yok')),
                        TextEntry::make('title')->label(__('Başlık'))->placeholder(__('Yok'))->columnSpanFull(),
                        TextEntry::make('body')->label(__('Metin'))->columnSpanFull(),
                        ImageEntry::make('photos')
                            ->label(__('Fotoğraflar'))
                            ->state(fn (Review $record): array => array_values(array_filter(array_map(
                                fn (mixed $path): ?string => is_string($path) ? ImageVariants::previewUrl($path, 480) : null,
                                (array) $record->photos,
                            ))))
                            ->imageHeight(120)
                            ->visible(fn (Review $record): bool => filled($record->photos))
                            ->columnSpanFull(),
                        TextEntry::make('video')
                            ->label(__('Video'))
                            ->state(__('Videoyu Aç'))
                            ->url(fn (Review $record): ?string => $record->playableVideo()['src'] ?? null, shouldOpenInNewTab: true)
                            ->visible(fn (Review $record): bool => filled($record->video))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Yazan'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('author_name')->label(__('Görünen Ad')),
                        IconEntry::make('is_verified')->label(__('Doğrulanmış Alıcı'))->boolean(),
                        TextEntry::make('created_at')->label(__('Gönderildi'))->dateTime('d.m.Y H:i'),
                        TextEntry::make('order')
                            ->label(__('Sipariş'))
                            ->state(fn (Review $record): ?string => $record->order?->number)
                            ->placeholder(__('Yok')),
                        TextEntry::make('rewarded_points')->label(__('Ödül Puanı'))->numeric(),
                        TextEntry::make('helpful')
                            ->label(__('Yararlı Bulan'))
                            ->state(fn (Review $record): string => $record->helpful_count.' / '.($record->helpful_count + $record->unhelpful_count)),
                    ]),
                Section::make(__('Karar'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('published_at')->label(__('Yayın Tarihi'))->dateTime('d.m.Y H:i')->placeholder(__('Yok')),
                        TextEntry::make('reject_reason')->label(__('Ret Gerekçesi'))->placeholder(__('Yok')),
                        TextEntry::make('reply')->label(__('Mağaza Yanıtı'))->placeholder(__('Yanıt yok'))->columnSpanFull(),
                    ]),
            ]);
    }
}
