<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Address;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The customer's address book, read-only: the customer keeps it from the
 * account; an order's address is corrected on the order itself.
 */
class AddressesRelationManager extends RelationManager
{
    protected static string $relationship = 'addresses';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Adresler');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CustomerResource::allows('view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['city', 'district', 'place']))
            ->columns([
                TextColumn::make('title')
                    ->label(__('Başlık'))
                    ->description(fn (Address $record): string => trim($record->first_name.' '.$record->last_name)),
                TextColumn::make('lines')
                    ->label(__('Adres'))
                    ->state(fn (Address $record): array => $record->lines())
                    ->listWithLineBreaks(),
                TextColumn::make('phone')
                    ->label(__('Telefon'))
                    ->placeholder(__('Yok')),
                TextColumn::make('billing_type')
                    ->label(__('Fatura'))
                    ->formatStateUsing(fn (Address $record): string => $record->company !== null
                        ? __(':company, vergi no :number', ['company' => $record->company, 'number' => $record->tax_number ?? __('Yok')])
                        : __('Bireysel'))
                    ->placeholder(__('Bireysel')),
                IconColumn::make('is_default')
                    ->label(__('Varsayılan'))
                    ->boolean()
                    ->alignCenter(),
            ])
            ->defaultSort('is_default', 'desc')
            ->emptyStateHeading(__('Kayıtlı adres yok'));
    }
}
