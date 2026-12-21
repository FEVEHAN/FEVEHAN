<?php

namespace App\Filament\Resources\SlugRedirects;

use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\SlugRedirects\Pages\ListSlugRedirects;
use App\Filament\Support\CatalogRoles;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Page;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Models\SlugRedirect;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Yönlendirmeler: the old root addresses that answer 301 to a record's
 * current address (App\Models\SlugRedirect). They are made when a slug is
 * changed; here an editor sees them and an administrator removes one that
 * should no longer lead anywhere (the address then answers 404).
 */
class SlugRedirectResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = SlugRedirect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('Yönlendirme');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Yönlendirmeler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('İçerik');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => CatalogRoles::EDITORS,
            'delete' => CatalogRoles::ADMIN,
            'deleteAny' => CatalogRoles::ADMIN,
        ];
    }

    /** What kind of record an address leads to. */
    public static function typeLabel(?string $type): string
    {
        return match ($type) {
            Product::class => __('Ürün'),
            Category::class => __('Kategori'),
            Page::class => __('Sayfa'),
            BlogPost::class => __('Yazı'),
            BlogCategory::class => __('Yazı Kategorisi'),
            Author::class => __('Yazar'),
            Scent::class => __('Koku Koleksiyonu'),
            ScentNote::class => __('Nota'),
            ScentFamily::class => __('Koku'),
            Occasion::class => __('Vesile'),
            default => (string) $type,
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('sluggable'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('slug')->label(__('Eski Adres'))->formatStateUsing(fn (string $state): string => '/'.$state.'/')->searchable(),
                TextColumn::make('locale')->label(__('Dil'))->badge()->formatStateUsing(fn (string $state): string => strtoupper($state)),
                TextColumn::make('sluggable_type')->label(__('Tür'))->formatStateUsing(fn (?string $state): string => self::typeLabel($state)),
                TextColumn::make('target')
                    ->label(__('Güncel Adres'))
                    ->state(fn (SlugRedirect $record): string => ($current = data_get($record->sluggable, 'slug.'.$record->locale) ?? data_get($record->sluggable, 'slug')) && is_string($current) ? '/'.$current.'/' : __('Kayıt silinmiş')),
                TextColumn::make('created_at')->label(__('Tarih'))->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('locale')->label(__('Dil'))->options(fn (): array => Locales::options()),
                SelectFilter::make('sluggable_type')->label(__('Tür'))->options(fn (): array => SlugRedirect::query()->distinct()->pluck('sluggable_type')->mapWithKeys(fn (string $type): array => [$type => self::typeLabel($type)])->all()),
            ])
            ->recordActions([DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->paginated([25, 50, 100])
            ->recordUrl(null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSlugRedirects::route('/'),
        ];
    }
}
