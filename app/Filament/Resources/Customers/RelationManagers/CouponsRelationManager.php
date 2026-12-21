<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Events\CouponAssigned;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Shared\Display;
use App\Models\Coupon;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The customer's personal coupons (welcome, birthday, review, manual …)
 * and their use; the administrator gives a new one with "Kupon Tanımla"
 * (CouponAssigned → e-mail coupon-assigned).
 */
class CouponsRelationManager extends RelationManager
{
    protected static string $relationship = 'coupons';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Kuponlar');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CustomerResource::allows('view');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /** "%15", "250,00 TL", "Ücretsiz Kargo". */
    public static function valueLabel(Coupon $coupon): string
    {
        return match ($coupon->type) {
            CouponType::Percent => '%'.number_text($coupon->value),
            CouponType::Amount => Display::money($coupon->value),
            default => $coupon->type->label(),
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('code')
            ->columns([
                TextColumn::make('code')
                    ->label(__('Kod'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable(),
                TextColumn::make('value')
                    ->label(__('İndirim'))
                    ->state(fn (Coupon $record): string => self::valueLabel($record))
                    ->alignEnd(),
                TextColumn::make('source')
                    ->label(__('Kaynak'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('used_count')
                    ->label(__('Kullanım'))
                    ->formatStateUsing(fn (Coupon $record): string => $record->usage_limit !== null
                        ? number_text($record->used_count).' / '.number_text($record->usage_limit)
                        : number_text($record->used_count))
                    ->alignEnd(),
                TextColumn::make('expires_at')
                    ->label(__('Son Gün'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->color(fn (Coupon $record): ?string => $record->expires_at?->isPast() ? 'danger' : null)
                    ->placeholder(__('Süresiz')),
                IconColumn::make('is_active')
                    ->label(__('Etkin'))
                    ->boolean()
                    ->alignCenter(),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                self::assignAction(),
            ])
            ->emptyStateHeading(__('Kişiye özel kupon yok'));
    }

    private static function assignAction(): Action
    {
        return Action::make('assignCoupon')
            ->label(__('Kupon Tanımla'))
            ->icon(Heroicon::OutlinedTicket)
            ->authorize(fn (): bool => CustomerResource::allows('assignCoupon'))
            ->visible(fn (): bool => CustomerResource::allows('assignCoupon'))
            ->modalHeading(__('Kupon Tanımla'))
            ->modalDescription(__('Tek kullanımlık, yalnız bu müşterinin kullanabileceği kod oluşturulur; müşteriye e-postayla bildirilir.'))
            ->modalSubmitActionLabel(__('Tanımla ve Bildir'))
            ->schema([
                Select::make('type')
                    ->label(__('Tür'))
                    ->options(CouponType::class)
                    ->default(CouponType::Percent->value)
                    ->required()
                    ->live(),
                TextInput::make('value')
                    ->label(fn (Get $get): string => self::isType($get('type'), CouponType::Percent) ? __('Yüzde') : __('Tutar (TL)'))
                    ->numeric()
                    ->minValue(fn (Get $get): float => self::isType($get('type'), CouponType::Percent) ? 1 : 0.01)
                    ->maxValue(fn (Get $get): ?float => self::isType($get('type'), CouponType::Percent) ? 100 : 100000)
                    ->required(fn (Get $get): bool => ! self::isType($get('type'), CouponType::FreeShipping))
                    ->hidden(fn (Get $get): bool => self::isType($get('type'), CouponType::FreeShipping)),
                TextInput::make('min_basket')
                    ->label(__('En Az Sepet (TL)'))
                    ->numeric()
                    ->minValue(0),
                DatePicker::make('expires_at')
                    ->label(__('Son Gün'))
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->default(now()->addDays(30)->toDateString())
                    ->minDate(now()->startOfDay())
                    ->required(),
                Textarea::make('description')
                    ->label(__('Açıklama'))
                    ->helperText(__('Müşteriye giden e-postada ve hesabındaki kupon listesinde görünür.'))
                    ->maxLength(255)
                    ->rows(2),
            ])
            ->action(function (array $data, RelationManager $livewire): void {
                /** @var User $customer */
                $customer = $livewire->getOwnerRecord();
                $type = $data['type'] instanceof CouponType ? $data['type'] : CouponType::from($data['type']);
                $description = filled($data['description'] ?? null) ? trim($data['description']) : null;

                $coupon = Coupon::query()->create([
                    'code' => self::newCode(),
                    'type' => $type,
                    'value' => match ($type) {
                        CouponType::Percent => (int) $data['value'],
                        CouponType::Amount => (int) Display::toKurus($data['value']),
                        default => 0,
                    },
                    'min_basket' => filled($data['min_basket'] ?? null) ? Display::toKurus($data['min_basket']) : 0,
                    'expires_at' => Carbon::parse($data['expires_at'])->endOfDay(),
                    'usage_limit' => 1,
                    'per_user_limit' => 1,
                    'used_count' => 0,
                    'single_use' => true,
                    'is_combinable' => false,
                    'user_id' => $customer->getKey(),
                    'source' => CouponSource::Manual,
                    'description' => $description !== null ? ['tr' => $description, 'en' => $description] : null,
                    'is_active' => true,
                ]);

                CouponAssigned::dispatch($coupon, $customer);

                Notification::make()->success()->title(__(':code kodu tanımlandı ve müşteriye bildirildi.', ['code' => $coupon->code]))->send();
            });
    }

    private static function isType(mixed $state, CouponType $type): bool
    {
        return ($state instanceof CouponType ? $state->value : $state) === $type->value;
    }

    /** "KISI-7QK2MD": unique among coupons. */
    private static function newCode(): string
    {
        do {
            $code = 'KISI-'.Str::upper(Str::random(6));
        } while (Coupon::query()->where('code', $code)->exists());

        return $code;
    }
}
