<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Models\Review;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** The product's reviews, newest first; a row opens the review. Read only. */
class ReviewsRelationManager extends RelationManager
{
    protected static string $relationship = 'reviews';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Değerlendirmeler');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->reviews()->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ReviewResource::canViewAny();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('Tarih'))->date('d.m.Y')->sortable(),
                TextColumn::make('rating')
                    ->label(__('Puan'))
                    ->formatStateUsing(fn (int $state): string => $state.' / 5')
                    ->color(fn (int $state): string => $state <= 2 ? 'danger' : ($state === 3 ? 'warning' : 'success')),
                TextColumn::make('body')
                    ->label(__('Değerlendirme'))
                    ->state(fn (Review $record): string => Str::limit(trim(($record->title ? $record->title.': ' : '').$record->body), 120))
                    ->wrap(),
                TextColumn::make('author_name')->label(__('Yazan')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state->label())
                    ->color(fn (ReviewStatus $state): string => ReviewsTable::statusColor($state)),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Review $record): ?string => ReviewResource::canView($record) ? ReviewResource::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading(__('Henüz değerlendirme yok'));
    }
}
