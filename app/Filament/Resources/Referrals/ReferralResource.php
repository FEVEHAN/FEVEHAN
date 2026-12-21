<?php

namespace App\Filament\Resources\Referrals;

use App\Enums\ReferralStatus;
use App\Filament\Resources\Referrals\Pages\ListReferrals;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Models\Referral;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Davetler: who invited whom through a member\'s link, where each invite
 * stands (opened, ordered and waiting, rewarded) and the points it earned.
 * Read only: the points follow the loyalty rules (Ayarlar › Puan Programı).
 */
class ReferralResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = Referral::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('Davet');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Davetler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Müşteriler');
    }

    protected static function roleAbilities(): array
    {
        return ['viewAny' => CatalogRoles::EDITORS];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['referrer', 'order']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('referrer.full_name')
                    ->label(__('Davet Eden'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('referrer', fn (Builder $user): Builder => $user->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))),
                TextColumn::make('referred_name')->label(__('Davet Edilen'))->searchable()->placeholder(__('Yok')),
                TextColumn::make('status')->label(__('Durum'))->badge(),
                TextColumn::make('points')->label(__('Puan'))->numeric()->alignEnd()->sortable(),
                TextColumn::make('order.number')->label(__('Sipariş'))->placeholder(__('Yok')),
                TextColumn::make('opened_at')->label(__('Açıldı'))->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('rewarded_at')->label(__('Ödüllendirildi'))->dateTime('d.m.Y H:i')->sortable()->placeholder(__('Yok')),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Durum'))->options(ReferralStatus::class),
            ])
            ->paginated([25, 50, 100])
            ->recordUrl(null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReferrals::route('/'),
        ];
    }
}
