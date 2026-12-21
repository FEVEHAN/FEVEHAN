<?php

namespace App\Filament\Resources\Carts;

use App\Filament\Resources\Carts\Pages\ListCarts;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\CatalogRoles;
use App\Models\Cart;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sepetler: the carts that hold something, a member\'s or a guest\'s, newest
 * first. "Hatırlatma gönderildi" shows where the abandoned-cart e-mail has
 * gone. Read only: a cart belongs to its visitor.
 */
class CartResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = Cart::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('Sepet');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sepetler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Satış');
    }

    protected static function roleAbilities(): array
    {
        return ['viewAny' => CatalogRoles::EDITORS];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->has('items')->with(['user', 'items.variant'])->withCount('items'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('customer')
                    ->label(__('Müşteri'))
                    ->state(fn (Cart $record): string => $record->user?->full_name ?? $record->email ?? __('Misafir'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where('email', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user): Builder => $user->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))),
                TextColumn::make('items_count')->label(__('Satır'))->numeric()->alignEnd(),
                TextColumn::make('subtotal')->label(__('Tutar'))->state(fn (Cart $record): string => Display::money($record->subtotal))->alignEnd(),
                TextColumn::make('coupon_code')->label(__('Kupon'))->placeholder(__('Yok')),
                IconColumn::make('reminded_at')->label(__('Hatırlatma Gönderildi'))->boolean()->state(fn (Cart $record): bool => $record->reminded_at !== null),
                TextColumn::make('updated_at')->label(__('Son İşlem'))->since()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('member')
                    ->label(__('Müşteri Türü'))
                    ->placeholder(__('Hepsi'))
                    ->trueLabel(__('Üye'))
                    ->falseLabel(__('Misafir'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('user_id'),
                        false: fn (Builder $query): Builder => $query->whereNull('user_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                Filter::make('abandoned')
                    ->label(__('Bir Saatten Uzun Süredir Beklayan'))
                    ->query(fn (Builder $query): Builder => $query->where('updated_at', '<', now()->subHour())),
            ])
            ->paginated([25, 50, 100])
            ->recordUrl(null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCarts::route('/'),
        ];
    }
}
