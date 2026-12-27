<?php

namespace App\Filament\Resources\Occasions;

use App\Filament\Resources\Occasions\Pages\CreateOccasion;
use App\Filament\Resources\Occasions\Pages\EditOccasion;
use App\Filament\Resources\Occasions\Pages\ListOccasions;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Occasion;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Önemli Günler: the days a customer can switch a reminder on for
 * (Hesabım › Hatırlatıcılar). The date shown is the next one; the daily
 * reminders:send moves it on after it passes. The Bayrams follow the
 * Diyanet calendar (config/occasions.php): a passed date with no listed
 * next one is marked "Tarih girilmeli" and is typed here.
 */
class OccasionResource extends Resource
{
    use AuthorizesByRole, ResolvesRecordsBySlug;

    protected static ?string $model = Occasion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 3;

    /** @return list<string> */
    protected static function recordAddressColumns(): array
    {
        return ['key'];
    }

    public static function getModelLabel(): string
    {
        return __('Önemli Gün');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Önemli Günler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Pazarlama');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Occasion ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Önemli Gün'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('key')
                        ->label(__('Anahtar'))
                        ->helperText(__('Yalnız küçük harf, rakam ve alt çizgi; kaydedildikten sonra değişmez.'))
                        ->required()
                        ->maxLength(30)
                        ->regex('/^[a-z0-9_]+$/')
                        ->unique(ignoreRecord: true)
                        ->disabledOn('edit'),
                    DatePicker::make('next_date')
                        ->label(__('Sonraki Tarih'))
                        ->helperText(__('Geçtikten sonra her yıl kendiliğinden ilerler; Bayramların tarihi Diyanet takviminden yazılır.'))
                        ->required()
                        ->native(false)
                        ->displayFormat('d.m.Y'),
                    Fields::translatableText('name', __('Ad'), 60, required: true),
                    Fields::translatableText('description', __('Kural'), 80),
                    ContentFields::icon(),
                    TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                    Toggle::make('default_on')
                        ->label(__('Yeni müşteriler için açık.'))
                        ->helperText(__('Müşteri kayıt olduğunda bu gün için hatırlatıcı açık gelir.'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('reminders'))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label(__('Gün'))
                    ->state(fn (Occasion $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (Occasion $record): ?string => $record->translate('description', 'tr') ?: null),
                TextColumn::make('next_date')
                    ->label(__('Sonraki Tarih'))
                    ->date('d.m.Y')
                    ->description(fn (Occasion $record): ?string => $record->needsDate() ? __('Tarih girilmeli') : null)
                    ->color(fn (Occasion $record): ?string => $record->needsDate() ? 'danger' : null)
                    ->placeholder(__('Yok')),
                IconColumn::make('default_on')->label(__('Varsayılan Açık'))->boolean()->toggleable(),
                TextColumn::make('reminders_count')->label(__('Hatırlatıcı'))->numeric()->alignEnd(),
            ])
            ->filters([
                TernaryFilter::make('default_on')->label(__('Varsayılan Açık')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['key'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOccasions::route('/'),
            'create' => CreateOccasion::route('/create'),
            'edit' => EditOccasion::route('/{record}/edit'),
        ];
    }
}
