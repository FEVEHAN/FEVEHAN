<?php

namespace App\Filament\Resources\Coupons\Schemas;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\ProductType;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\Coupon;
use App\Models\User;
use App\Support\Localization\Locales;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * The coupon form (docs/40-blueprints/coupons.md › Form): the value is a
 * percent or lira by type, every amount is typed in lira and stored in
 * kuruş, the customer of a personal coupon is chosen once.
 */
class CouponForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components(array_values(self::parts()));
    }

    /**
     * The form in its parts, each under its Turkish name: the page shows them
     * one under the other, a new coupon walks through them as steps.
     *
     * @return array<string, Component>
     */
    public static function parts(): array
    {
        return [
            'Kupon' => Section::make(__('Kupon'))
                ->columns(2)
                ->schema([
                    Callout::make(__('Kullanılmış kupon'))
                        ->description(__('Bu kupon kullanıldığı için silinemez; kullanımı durdurmak için pasifleştirin.'))
                        ->warning()
                        ->visible(fn (?Coupon $record): bool => $record !== null && $record->used_count > 0)
                        ->columnSpanFull(),
                    TextInput::make('code')
                        ->label(__('Kod'))
                        ->required()
                        ->maxLength(40)
                        ->regex('/^[A-Za-z0-9-]+$/')
                        ->validationMessages(['regex' => __('Kod yalnız harf, rakam ve tire içerebilir.')])
                        ->helperText(__('Kayıtta büyük harfe çevrilir.'))
                        ->rules([
                            fn (?Coupon $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                $taken = Coupon::query()
                                    ->forCode((string) $value)
                                    ->when($record !== null, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                                    ->exists();

                                if ($taken) {
                                    $fail(__('Bu kod başka bir kuponda kullanılıyor.'));
                                }
                            },
                        ]),
                    ToggleButtons::make('type')
                        ->label(__('Tür'))
                        ->options(CouponType::class)
                        ->default(CouponType::Percent)
                        ->inline()
                        ->required()
                        ->live(),
                    TextInput::make('value')
                        ->label(fn (Get $get): string => self::type($get('type')) === CouponType::Amount ? __('İndirim Tutarı') : __('İndirim Oranı'))
                        ->numeric()
                        ->required()
                        ->visible(fn (Get $get): bool => self::type($get('type')) !== CouponType::FreeShipping)
                        ->prefix(fn (Get $get): ?string => self::type($get('type')) === CouponType::Percent ? '%' : null)
                        ->suffix(fn (Get $get): ?string => self::type($get('type')) === CouponType::Amount ? 'TL' : null)
                        ->minValue(fn (Get $get): float => self::type($get('type')) === CouponType::Percent ? 1 : 0.01)
                        ->maxValue(fn (Get $get): ?int => self::type($get('type')) === CouponType::Percent ? 100 : 1_000_000)
                        ->rules(fn (Get $get): array => self::type($get('type')) === CouponType::Percent ? ['integer'] : [])
                        ->formatStateUsing(fn (mixed $state, ?Coupon $record): mixed => $record?->type === CouponType::Amount ? Display::toLira($state) : $state)
                        ->dehydrateStateUsing(fn (mixed $state, Get $get): int => match (self::type($get('type'))) {
                            CouponType::Amount => (int) Display::toKurus($state),
                            CouponType::Percent => (int) $state,
                            default => 0,
                        }),
                    TextInput::make('max_discount')
                        ->label(__('En Çok İndirim'))
                        ->numeric()
                        ->minValue(0.01)
                        ->suffix('TL')
                        ->helperText(__('Boş bırakılırsa sınır yoktur.'))
                        ->visible(fn (Get $get): bool => self::type($get('type')) === CouponType::Percent)
                        ->formatStateUsing(fn (mixed $state): ?float => Display::toLira($state))
                        ->dehydrateStateUsing(fn (mixed $state): ?int => Display::toKurus($state)),
                    Select::make('source')
                        ->label(__('Kaynak'))
                        ->options(CouponSource::class)
                        ->default(CouponSource::Campaign)
                        ->required(),
                    Toggle::make('is_active')
                        ->label(__('Etkin'))
                        ->default(true)
                        ->inline(false),
                    Grid::make(2)
                        ->columnSpanFull()
                        ->schema([
                            TextInput::make('source_label.tr')
                                ->label(__('Kaynak Satırı (Türkçe)'))
                                ->maxLength(80)
                                ->helperText(__('Kuponun üstünde kaynak yerine görünür; örneğin “Kış Kampanyası”.')),
                            ...array_map(
                                fn (string $locale): TextInput => TextInput::make("source_label.{$locale}")
                                    ->label(__('Kaynak Satırı (:language)', ['language' => Fields::localeLabel($locale)]))
                                    ->maxLength(80),
                                Locales::others(),
                            ),
                            TextInput::make('description.tr')
                                ->label(__('Açıklama (Türkçe)'))
                                ->maxLength(200)
                                ->helperText(__('Sepette kodun altında görünür; örneğin “Mum ve difüzörlerde geçerli.”')),
                            ...array_map(
                                fn (string $locale): TextInput => TextInput::make("description.{$locale}")
                                    ->label(__('Açıklama (:language)', ['language' => Fields::localeLabel($locale)]))
                                    ->maxLength(200),
                                Locales::others(),
                            ),
                        ]),
                ]),
            'Koşullar' => Section::make(__('Koşullar'))
                ->columns(2)
                ->schema([
                    TextInput::make('min_basket')
                        ->label(__('En Az Sepet'))
                        ->numeric()
                        ->minValue(0)
                        ->suffix('TL')
                        ->default(0)
                        ->formatStateUsing(fn (mixed $state): ?float => Display::toLira($state))
                        ->dehydrateStateUsing(fn (mixed $state): int => Display::toKurus($state) ?? 0),
                    Select::make('product_types')
                        ->label(__('Geçerli Ürün Türleri'))
                        ->multiple()
                        ->options(self::productTypeOptions())
                        ->placeholder(__('Tüm ürünler'))
                        ->dehydrateStateUsing(fn (mixed $state): ?array => filled($state) ? array_values((array) $state) : null),
                    DateTimePicker::make('starts_at')
                        ->label(__('Başlangıç'))
                        ->seconds(false)
                        ->dehydrateStateUsing(Fields::keepsSeconds('starts_at')),
                    DateTimePicker::make('expires_at')
                        ->label(__('Bitiş'))
                        ->seconds(false)
                        ->dehydrateStateUsing(Fields::keepsSeconds('expires_at', dayEnd: true))
                        ->after(fn (Get $get): ?string => filled($get('starts_at')) ? 'starts_at' : null),
                    TextInput::make('usage_limit')
                        ->label(__('Toplam Kullanım Sınırı'))
                        ->integer()
                        ->minValue(1)
                        ->helperText(__('Boş bırakılırsa sınır yoktur.')),
                    TextInput::make('per_user_limit')
                        ->label(__('Kişi Başı Sınır'))
                        ->integer()
                        ->minValue(1)
                        ->helperText(__('Boş bırakılırsa sınır yoktur.')),
                    Toggle::make('single_use')
                        ->label(__('Tek Kullanımlık'))
                        ->helperText(__('Açıksa her müşteri kuponu bir kez kullanır.')),
                ]),
            'Kişiye Özel' => Section::make(__('Kişiye Özel'))
                ->description(__('Bir müşteri seçilirse kupon yalnız onun hesabında geçer ve kendisine e-postayla bildirilir.'))
                ->schema([
                    self::customerSelect('user_id')
                        ->disabledOn('edit')
                        ->helperText(fn (string $operation): ?string => $operation === 'edit'
                            ? __('Kuponun sahibi değiştirilmez; yanlış kişiye gittiyse kuponu pasifleştirip yenisini tanımlayın.')
                            : null),
                ]),
        ];
    }

    /** A customer picker searching name, e-mail and customer number (customers only). */
    public static function customerSelect(string $name): Select
    {
        return Select::make($name)
            ->label(__('Müşteri'))
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => User::query()
                ->customers()
                ->where(fn (Builder $query) => $query
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('customer_number', 'like', '%'.mb_strtoupper($search).'%'))
                ->orderBy('first_name')
                ->limit(20)
                ->get()
                ->mapWithKeys(fn (User $user): array => [$user->getKey() => self::customerLabel($user)])
                ->all())
            ->getOptionLabelUsing(function (mixed $value): ?string {
                $user = User::query()->customers()->find($value);

                return $user !== null ? self::customerLabel($user) : null;
            })
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && ! User::query()->customers()->whereKey($value)->exists()) {
                        $fail(__('Müşteri bulunamadı.'));
                    }
                },
            ]);
    }

    /** "Elif Demir · elif@fevehan.com · MUS-000123". */
    public static function customerLabel(User $user): string
    {
        return implode(' · ', array_filter([$user->full_name, $user->email, $user->customer_number]));
    }

    /**
     * The form data as the model stores it: a free-shipping coupon has no
     * value or cap, empty translations are null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $type = self::type($data['type'] ?? null);

        if ($type === CouponType::FreeShipping) {
            $data['value'] = 0;
        }

        if ($type !== CouponType::Percent) {
            $data['max_discount'] = null;
        }

        foreach (['source_label', 'description'] as $key) {
            if (array_key_exists($key, $data)) {
                $translations = array_filter((array) $data[$key], fn (mixed $text): bool => filled($text));
                $data[$key] = $translations !== [] ? $translations : null;
            }
        }

        return $data;
    }

    public static function type(mixed $state): ?CouponType
    {
        return $state instanceof CouponType ? $state : CouponType::tryFrom((string) $state);
    }

    /** @return array<string, string> */
    private static function productTypeOptions(): array
    {
        return collect(ProductType::cases())
            ->reject(fn (ProductType $type): bool => $type === ProductType::GiftCard)
            ->mapWithKeys(fn (ProductType $type): array => [$type->value => $type->label()])
            ->all();
    }
}
