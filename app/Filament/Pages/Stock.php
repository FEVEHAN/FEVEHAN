<?php

namespace App\Filament\Pages;

use App\Enums\ProductType;
use App\Filament\Imports\StockCountImporter;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\Options;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Stock (docs/40-blueprints/stock.md): every counted size in one table,
 * the sold out and the low ones apart, the customers waiting for them,
 * and a quick correction that goes through ProductVariant::save(), so a
 * size coming back (0 → more) announces StockReplenished.
 */
class Stock extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'stock';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Katalog');
    }

    public static function getNavigationLabel(): string
    {
        return __('Stok');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Stok');
    }

    public static function canAccess(): bool
    {
        return CatalogRoles::has(CatalogRoles::EDITORS);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = self::counts()['out'] + self::counts()['low'];

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return self::counts()['out'] > 0 ? 'danger' : 'warning';
    }

    public function getSubheading(): ?string
    {
        $counts = self::counts();

        return __(':out tükendi · :low eşik altında · :alerts bekleyen stok bildirimi', $counts);
    }

    /**
     * Sold out sizes, sizes at or under their threshold, and the stock
     * alerts not yet sent.
     *
     * @return array{out: int, low: int, alerts: int}
     */
    public static function counts(): array
    {
        return once(fn (): array => [
            'out' => self::state(ProductVariant::query(), 'out')->count(),
            'low' => self::state(ProductVariant::query(), 'low')->count(),
            'alerts' => StockAlert::query()->whereNull('notified_at')->count(),
        ]);
    }

    /** The store's default low-stock threshold. */
    public static function defaultThreshold(): int
    {
        return (int) config('shop.low_stock_threshold', 5);
    }

    /**
     * @param  Builder<ProductVariant>  $query
     * @return Builder<ProductVariant>
     */
    public static function state(Builder $query, ?string $state): Builder
    {
        $threshold = 'coalesce(product_variants.low_stock_threshold, '.self::defaultThreshold().')';

        return match ($state) {
            'out' => $query->whereNotNull('stock')->where('stock', '<=', 0),
            'low' => $query->where('stock', '>', 0)->whereRaw("stock <= {$threshold}"),
            'ok' => $query->whereRaw("stock > {$threshold}"),
            default => $query,
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ProductVariant::query()
                ->whereNotNull('stock')
                ->with('product')
                ->addSelect(['waiting_alerts' => StockAlert::query()
                    ->selectRaw('count(*)')
                    ->whereColumn('stock_alerts.product_variant_id', 'product_variants.id')
                    ->whereNull('notified_at')]))
            ->defaultSort('stock')
            ->columns([
                TextColumn::make('product')
                    ->label(__('Ürün'))
                    ->state(fn (ProductVariant $record): ?string => $record->product?->translate('name', 'tr'))
                    ->url(fn (ProductVariant $record): ?string => $record->product !== null ? ProductResource::getUrl('edit', ['record' => $record->product]) : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->whereHas('product', fn (Builder $query): Builder => $query->where('search_text', 'like', '%'.ProductResource::searchTerm($search).'%'))
                        ->orWhere('sku', 'like', '%'.mb_strtoupper($search).'%'))),
                TextColumn::make('name')->label(__('Boy'))->state(fn (ProductVariant $record): ?string => $record->translate('name', 'tr')),
                TextColumn::make('sku')->label(__('SKU'))->fontFamily(FontFamily::Mono)->copyable(),
                TextColumn::make('stock')
                    ->label(__('Stok'))
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->summarize(Sum::make()->label(__('Toplam'))->numeric())
                    ->color(fn (ProductVariant $record): string => self::colorOf($record)),
                TextColumn::make('threshold')
                    ->label(__('Eşik'))
                    ->state(fn (ProductVariant $record): int => $record->low_stock_threshold ?? self::defaultThreshold())
                    ->description(fn (ProductVariant $record): ?string => $record->low_stock_threshold === null ? __('varsayılan') : null),
                TextColumn::make('state')
                    ->label(__('Durum'))
                    ->state(fn (ProductVariant $record): string => self::stateOf($record))
                    ->formatStateUsing(fn (string $state): string => self::stateLabels()[$state])
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'out' => 'danger',
                        'low' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('waiting_alerts')
                    ->label(__('Bekleyen Bildirim'))
                    ->numeric()
                    ->sortable()
                    ->color(fn (int $state): ?string => $state > 0 ? 'info' : null),
                TextColumn::make('updated_at')->label(__('Güncellenme'))->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label(__('Durum'))
                    ->options(self::stateLabels())
                    ->query(fn (Builder $query, array $data): Builder => self::state($query, $data['value'] ?? null)),
                Filter::make('waiting')
                    ->label(__('Bekleyen Bildirimi Olanlar'))
                    ->query(fn (Builder $query): Builder => $query->whereExists(fn (QueryBuilder $query) => $query
                        ->select(DB::raw(1))
                        ->from('stock_alerts')
                        ->whereColumn('stock_alerts.product_variant_id', 'product_variants.id')
                        ->whereNull('notified_at'))),
                SelectFilter::make('type')
                    ->label(__('Ürün Türü'))
                    ->options(collect(ProductType::cases())->mapWithKeys(fn (ProductType $type): array => [$type->value => $type->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereHas('product', fn (Builder $query): Builder => $query->where('type', $data['value']))),
                SelectFilter::make('category')
                    ->label(__('Kategori'))
                    ->options(fn (): array => Options::categories())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereHas('product', fn (Builder $query): Builder => $query->where('category_id', $data['value']))),
            ])
            ->headerActions([
                ImportAction::make()
                    ->label(__('Sayım Yükle'))
                    ->importer(StockCountImporter::class)
                    ->color('gray'),
            ])
            ->recordActions([
                $this->adjustAction(),
                $this->thresholdAction(),
            ]);
    }

    public function adjustAction(): Action
    {
        return Action::make('adjust')
            ->label(__('Stok Düzelt'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->modalHeading(fn (ProductVariant $record): string => $record->product?->translate('name', 'tr').' · '.$record->translate('name', 'tr'))
            ->modalDescription(fn (ProductVariant $record): string => __('Şu anki stok: :stock.', ['stock' => $record->stock]))
            ->schema([
                Radio::make('mode')
                    ->label(__('Kip'))
                    ->options([
                        'set' => __('Yeni Stok (sayım)'),
                        'change' => __('Ekle ya da Çıkar (mal kabulü, fire)'),
                    ])
                    ->default('set')
                    ->inline()
                    ->live()
                    ->required(),
                TextInput::make('quantity')
                    ->label(fn (Get $get): string => $get('mode') === 'change' ? __('Değişim (+ ya da −)') : __('Yeni Stok'))
                    ->integer()
                    ->required()
                    ->minValue(fn (Get $get): ?int => $get('mode') === 'set' ? 0 : null)
                    ->notIn(fn (Get $get): array => $get('mode') === 'change' ? ['0'] : [])
                    ->maxValue(1000000),
            ])
            ->action(function (ProductVariant $record, array $data): void {
                $quantity = (int) $data['quantity'];
                $stock = $data['mode'] === 'change' ? (int) $record->stock + $quantity : $quantity;

                if ($stock < 0) {
                    throw ValidationException::withMessages([
                        'mountedActions.0.data.quantity' => __('Stok eksiye düşemez; en çok :stock adet çıkarılabilir.', ['stock' => (int) $record->stock]),
                    ]);
                }

                $record->stock = $stock;
                $record->save();

                Notification::make()
                    ->success()
                    ->title(__('Stok Güncellendi'))
                    ->body(__('Yeni stok: :stock.', ['stock' => $stock]))
                    ->send();
            });
    }

    public function thresholdAction(): Action
    {
        return Action::make('threshold')
            ->label(__('Eşik'))
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('gray')
            ->fillForm(fn (ProductVariant $record): array => ['low_stock_threshold' => $record->low_stock_threshold])
            ->schema([
                TextInput::make('low_stock_threshold')
                    ->label(__('Kritik Eşik'))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100000)
                    ->placeholder((string) self::defaultThreshold())
                    ->helperText(__('Boşsa mağaza varsayılanı (:count) kullanılır.', ['count' => self::defaultThreshold()])),
            ])
            ->action(function (ProductVariant $record, array $data): void {
                $record->update(['low_stock_threshold' => filled($data['low_stock_threshold']) ? (int) $data['low_stock_threshold'] : null]);

                Notification::make()->success()->title(__('Eşik kaydedildi.'))->send();
            });
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            'out' => __('Tükendi'),
            'low' => __('Kritik'),
            'ok' => __('Yeterli'),
        ];
    }

    public static function stateOf(ProductVariant $variant): string
    {
        $threshold = $variant->low_stock_threshold ?? self::defaultThreshold();

        return match (true) {
            (int) $variant->stock <= 0 => 'out',
            $variant->stock <= $threshold => 'low',
            default => 'ok',
        };
    }

    public static function colorOf(ProductVariant $variant): string
    {
        return match (self::stateOf($variant)) {
            'out' => 'danger',
            'low' => 'warning',
            default => 'gray',
        };
    }
}
