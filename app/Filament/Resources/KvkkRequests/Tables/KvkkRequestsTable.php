<?php

namespace App\Filament\Resources\KvkkRequests\Tables;

use App\Enums\RequestStatus;
use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\KvkkRequests\Support\KvkkLabels;
use App\Filament\Resources\Shared\Display;
use App\Models\KvkkRequest;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class KvkkRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label(__('Numara'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable(),
                TextColumn::make('name')
                    ->label(__('Ad Soyad'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('E-posta'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('requests')
                    ->label(__('Talepler'))
                    ->state(fn (KvkkRequest $record): array => KvkkLabels::rights($record, short: true))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('created_at')
                    ->label(__('Başvuru Tarihi'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->sortable(),
                TextColumn::make('due_at')
                    ->label(__('Son Gün'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->sortable(),
                TextColumn::make('deadline')
                    ->label(__('Kalan Süre'))
                    ->state(fn (KvkkRequest $record): ?string => KvkkRequestResource::deadlineLabel($record))
                    ->badge()
                    ->color(fn (KvkkRequest $record): string => KvkkRequestResource::deadlineColor($record))
                    ->placeholder(__('Yok')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('case when status in (?, ?) then 0 else 1 end', [RequestStatus::Received->value, RequestStatus::InProgress->value])
                ->orderBy('due_at')
                ->orderBy('id'))
            ->filters([
                InboxLinks::statusFilter(),
                Filter::make('overdue')
                    ->label(__('Süresi Geçenler'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query
                        ->whereIn('status', KvkkRequestResource::OPEN)
                        ->whereDate('due_at', '<', today())),
                InboxLinks::dateFilter(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(RequestStatusActions::make(KvkkRequestResource::class, summaryRequired: true)),
            ])
            ->emptyStateHeading(__('Açık başvuru yok'))
            ->emptyStateDescription(__('Yeni başvurular burada görünür; yanıtlananları görmek için durum filtresini değiştirin.'));
    }
}
