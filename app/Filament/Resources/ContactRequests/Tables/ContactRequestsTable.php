<?php

namespace App\Filament\Resources\ContactRequests\Tables;

use App\Domain\Content\ContactTopics;
use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\Shared\Display;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ContactRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label(__('Numara'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable(),
                TextColumn::make('topic')
                    ->label(__('Konu'))
                    ->formatStateUsing(fn (?string $state): ?string => ContactTopics::label($state) ?? $state),
                TextColumn::make('name')
                    ->label(__('Ad Soyad'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('E-posta'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('order_number')
                    ->label(__('Sipariş Numarası'))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder(__('Yok'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('Alındı'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
                TextColumn::make('answered_at')
                    ->label(__('Yanıtlandı'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                InboxLinks::statusFilter(),
                SelectFilter::make('topic')
                    ->label(__('Konu'))
                    ->options(ContactTopics::options()),
                InboxLinks::dateFilter(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(RequestStatusActions::make(ContactRequestResource::class)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('Açık mesaj yok'))
            ->emptyStateDescription(__('Yeni mesajlar burada görünür; yanıtlananları görmek için durum filtresini değiştirin.'));
    }
}
