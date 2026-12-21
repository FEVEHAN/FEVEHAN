<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\ReviewStatus;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Models\ProductQuestion;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** The questions asked about the product, newest first; a row opens the question. Read only. */
class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Sorular');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->questions()->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ProductQuestionResource::canViewAny();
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
                TextColumn::make('question')
                    ->label(__('Soru'))
                    ->formatStateUsing(fn (string $state): string => Str::limit($state, 120))
                    ->wrap(),
                TextColumn::make('author_name')->label(__('Soran')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state === ReviewStatus::Rejected ? __('Yayınlanmadı') : $state->label())
                    ->color(fn (ReviewStatus $state): string => ReviewsTable::statusColor($state)),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (ProductQuestion $record): ?string => ProductQuestionResource::canView($record) ? ProductQuestionResource::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading(__('Henüz soru yok'));
    }
}
