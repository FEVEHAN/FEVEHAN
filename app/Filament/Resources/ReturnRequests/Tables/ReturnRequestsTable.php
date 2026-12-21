<?php

namespace App\Filament\Resources\ReturnRequests\Tables;

use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Filament\Exports\ReturnRequestExporter;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Resources\Shared\DateRangeFilter;
use App\Filament\Resources\Shared\Display;
use App\Models\ReturnRequest;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The return list (docs/40-blueprints/return-requests.md › Tablo). */
class ReturnRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('order'))
            ->groups([
                Group::make('status')->label(__('Durum'))->getTitleFromRecordUsing(fn (ReturnRequest $record): string => $record->status->label()),
            ])
            ->recordClasses(fn (ReturnRequest $record): ?string => $record->inspect_by?->isPast() && $record->status->isOpen() ? 'bg-danger-50 dark:bg-danger-400/10' : null)
            ->columns([
                TextColumn::make('number')
                    ->label(__('İade No'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->copyable()
                    ->sortable(),
                TextColumn::make('order.number')
                    ->label(__('Sipariş No'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->url(fn (ReturnRequest $record): ?string => $record->order !== null && OrderResource::canView($record->order)
                        ? OrderResource::getUrl('view', ['record' => $record->order])
                        : null),
                TextColumn::make('order.customer_name')
                    ->label(__('Müşteri'))
                    ->description(fn (ReturnRequest $record): ?string => $record->order?->email),
                TextColumn::make('resolution')
                    ->label(__('Çözüm')),
                TextColumn::make('reason_label')
                    ->label(__('Neden'))
                    ->toggleable(),
                TextColumn::make('refund_amount')
                    ->label(__('Tutar'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd()
                    ->summarize(Sum::make()->label(__('Toplam'))->formatStateUsing(fn ($state): string => Display::money((int) $state)))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('inspect_by')
                    ->label(__('Kontrol Son Günü'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->color(fn (ReturnRequest $record): ?string => $record->inspect_by?->isPast() ? 'danger' : null)
                    ->placeholder(__('Yok'))
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(ReturnStatus::class)
                    ->multiple(),
                SelectFilter::make('resolution')
                    ->label(__('Çözüm'))
                    ->options(ReturnResolution::class),
                SelectFilter::make('reason')
                    ->label(__('Neden'))
                    ->options(fn (): array => collect(ReturnRequest::REASONS)->map(fn (string $label): string => __($label))->all()),
                SelectFilter::make('refund_to')
                    ->label(__('Para Nereye'))
                    ->options(fn (): array => collect(ReturnRequest::REFUND_TO)->map(fn (string $label): string => __($label))->all()),
                DateRangeFilter::make('created_at', __('Talep Tarihi')),
                Filter::make('inspection_overdue')
                    ->label(__('Kontrol Süresi Geçenler'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', ReturnStatus::Inspecting->value)
                        ->where('inspect_by', '<', now())),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(['md' => 3, 'xl' => 6])
            ->persistFiltersInSession()
            ->headerActions([
                ExportAction::make()
                    ->label(__('Dışa Aktar'))
                    ->exporter(ReturnRequestExporter::class)
                    ->visible(fn (): bool => ReturnRequestResource::allows('export')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label(__('Seçilenleri Dışa Aktar'))
                        ->exporter(ReturnRequestExporter::class)
                        ->visible(fn (): bool => ReturnRequestResource::allows('export')),
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading(__('İade talebi bulunamadı'));
    }
}
