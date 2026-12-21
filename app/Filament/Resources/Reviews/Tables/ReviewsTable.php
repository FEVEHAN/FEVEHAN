<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\ReviewActions;
use App\Filament\Support\Options;
use App\Models\Review;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ReviewsTable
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
                    ->state(fn (Review $record): ?string => $record->product?->translate('name', 'tr'))
                    ->description(fn (Review $record): ?string => $record->translate('variant_name', 'tr')),
                TextColumn::make('rating')
                    ->label(__('Puan'))
                    ->formatStateUsing(fn (int $state): string => $state.' / 5')
                    ->color(fn (int $state): string => $state <= 2 ? 'danger' : ($state === 3 ? 'warning' : 'success'))
                    ->sortable(),
                TextColumn::make('body')
                    ->label(__('Değerlendirme'))
                    ->state(fn (Review $record): string => Str::limit(trim(($record->title ? $record->title.': ' : '').$record->body), 120))
                    ->wrap()
                    ->searchable(['title', 'body', 'author_name']),
                TextColumn::make('author_name')->label(__('Yazan'))->toggleable(),
                IconColumn::make('is_verified')->label(__('Doğrulanmış Alıcı'))->boolean()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('has_photos')->label(__('Fotoğraf'))->state(fn (Review $record): bool => filled($record->photos))->boolean()->toggleable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state->label())
                    ->color(fn (ReviewStatus $state): string => self::statusColor($state)),
                TextColumn::make('rewarded_points')->label(__('Ödül Puanı'))->numeric()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(collect(ReviewStatus::cases())->mapWithKeys(fn (ReviewStatus $status): array => [$status->value => $status->label()])->all())
                    ->default(ReviewStatus::Pending->value),
                SelectFilter::make('rating')->label(__('Puan'))->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1']),
                SelectFilter::make('product_id')->label(__('Ürün'))->options(fn (): array => Options::products())->searchable(),
                TernaryFilter::make('photos')
                    ->label(__('Fotoğraflı'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('photos')->where('photos', '!=', '[]'),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereNull('photos')->orWhere('photos', '[]')),
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    ReviewActions::publish(),
                    ReviewActions::reject(),
                    ReviewActions::reply(),
                    ReviewActions::remove(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ReviewActions::bulkPublish(),
                    ReviewActions::bulkReject(),
                ]),
            ]);
    }

    public static function statusColor(ReviewStatus $status): string
    {
        return match ($status) {
            ReviewStatus::Pending => 'warning',
            ReviewStatus::Published => 'success',
            ReviewStatus::Rejected => 'danger',
            ReviewStatus::Removed => 'gray',
        };
    }
}
