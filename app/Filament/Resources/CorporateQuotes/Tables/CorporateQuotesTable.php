<?php

namespace App\Filament\Resources\CorporateQuotes\Tables;

use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\CorporateQuotes\Support\QuoteDetails;
use App\Filament\Resources\Shared\Display;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CorporateQuotesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label(__('Numara'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable(),
                TextColumn::make('company')
                    ->label(__('Firma'))
                    ->searchable(),
                TextColumn::make('name')
                    ->label(__('Yetkili'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('quantity')
                    ->label(__('Adet'))
                    ->formatStateUsing(fn (?int $state): string => number_text((int) $state))
                    ->alignment(Alignment::End)
                    ->extraAttributes(['class' => 'tabular-nums'])
                    ->sortable(),
                TextColumn::make('budget_per_person')
                    ->label(__('Kişi Başı Bütçe'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->placeholder(__('Yok'))
                    ->alignment(Alignment::End)
                    ->extraAttributes(['class' => 'tabular-nums'])
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('delivery_date')
                    ->label(__('Teslim Tarihi'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('Alındı'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                InboxLinks::statusFilter(),
                SelectFilter::make('tier')
                    ->label(__('Adet Kademesi'))
                    ->options(QuoteDetails::tierOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $bounds = QuoteDetails::tierBounds($data['value'] ?? null);

                        return $bounds === null ? $query : $query
                            ->where('quantity', '>=', $bounds['min'])
                            ->when($bounds['max'] !== null, fn (Builder $query): Builder => $query->where('quantity', '<=', $bounds['max']));
                    }),
                TernaryFilter::make('logo_print')
                    ->label(__('Logo Baskısı')),
                InboxLinks::dateFilter(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(4)
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(RequestStatusActions::make(CorporateQuoteResource::class)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('Açık teklif isteği yok'))
            ->emptyStateDescription(__('Yeni istekler burada görünür; yanıtlananları görmek için durum filtresini değiştirin.'));
    }
}
