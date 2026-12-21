<?php

namespace App\Filament\Resources\ProductQuestions\Tables;

use App\Enums\ReviewStatus;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Filament\Support\Options;
use App\Models\ProductQuestion;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ProductQuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('product'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Tarih'))->date('d.m.Y')->sortable(),
                TextColumn::make('product')
                    ->label(__('Ürün'))
                    ->state(fn (ProductQuestion $record): ?string => $record->product?->translate('name', 'tr')),
                TextColumn::make('question')
                    ->label(__('Soru'))
                    ->formatStateUsing(fn (string $state): string => Str::limit($state, 120))
                    ->description(fn (ProductQuestion $record): ?string => filled($record->answer) ? Str::limit((string) $record->answer, 100) : null)
                    ->wrap()
                    ->searchable(['question', 'answer', 'author_name']),
                TextColumn::make('author_name')->label(__('Soran'))->toggleable(),
                TextColumn::make('locale')->label(__('Dil'))->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state === ReviewStatus::Rejected ? __('Yayınlanmadı') : $state->label())
                    ->color(fn (ReviewStatus $state): string => ReviewsTable::statusColor($state)),
                TextColumn::make('helpful_count')->label(__('Yararlı'))->numeric()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options([
                        ReviewStatus::Pending->value => __('Yanıt Bekliyor'),
                        ReviewStatus::Published->value => __('Yayında'),
                        ReviewStatus::Rejected->value => __('Yayınlanmadı'),
                    ])
                    ->default(ReviewStatus::Pending->value),
                TernaryFilter::make('answered')
                    ->label(__('Yanıtlandı'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('answer'),
                        false: fn (Builder $query): Builder => $query->whereNull('answer'),
                    ),
                SelectFilter::make('product_id')->label(__('Ürün'))->options(fn (): array => Options::products())->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    ProductQuestionResource::answerAction(),
                    ProductQuestionResource::rejectAction(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
