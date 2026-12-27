<?php

namespace App\Filament\Resources\Coupons\Schemas;

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Shared\Display;
use App\Models\Coupon;
use App\Models\Order;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

/**
 * The coupon page: the coupon, its conditions and its usage report
 * (docs/40-blueprints/coupons.md › Görüntüleme).
 */
class CouponInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Kupon'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('code')
                            ->label(__('Kod'))
                            ->fontFamily(FontFamily::Mono)
                            ->weight('medium')
                            ->copyable(),
                        TextEntry::make('type')
                            ->label(__('Tür')),
                        TextEntry::make('value')
                            ->label(__('Değer'))
                            ->formatStateUsing(fn (Coupon $record): string => CouponResource::valueText($record)),
                        TextEntry::make('source')
                            ->label(__('Kaynak'))
                            ->formatStateUsing(fn (Coupon $record): string => $record->source_text),
                        IconEntry::make('is_active')
                            ->label(__('Etkin'))
                            ->boolean(),
                        TextEntry::make('description')
                            ->label(__('Açıklama'))
                            ->state(fn (Coupon $record): ?string => $record->description)
                            ->placeholder(__('Yok'))
                            ->columnSpan(2),
                    ]),
                Section::make(__('Koşullar'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('min_basket')
                            ->label(__('En Az Sepet'))
                            ->formatStateUsing(fn (int $state): string => $state > 0 ? Display::money($state) : __('Tutardan bağımsız')),
                        TextEntry::make('max_discount')
                            ->label(__('En Çok İndirim'))
                            ->formatStateUsing(fn (mixed $state): string => Display::money($state))
                            ->placeholder(__('Sınır yok')),
                        TextEntry::make('product_types')
                            ->label(__('Geçerli Ürün Türleri'))
                            ->state(fn (Coupon $record): string => filled($record->product_types)
                                ? collect($record->product_types)->map(fn (string $type): string => ProductType::tryFrom($type)?->label() ?? $type)->implode(', ')
                                : __('Tüm ürünler')),
                        TextEntry::make('starts_at')
                            ->label(__('Başlangıç'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                            ->placeholder(__('Hemen')),
                        TextEntry::make('expires_at')
                            ->label(__('Bitiş'))
                            ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                            ->color(fn (Coupon $record): ?string => $record->is_expired ? 'danger' : null)
                            ->placeholder(__('Süresiz')),
                        TextEntry::make('usage_limit')
                            ->label(__('Toplam Kullanım Sınırı'))
                            ->formatStateUsing(fn (int $state): string => number_text($state))
                            ->placeholder(__('Sınır yok')),
                        TextEntry::make('per_user_limit')
                            ->label(__('Kişi Başı Sınır'))
                            ->formatStateUsing(fn (int $state): string => number_text($state))
                            ->placeholder(__('Sınır yok')),
                        IconEntry::make('single_use')
                            ->label(__('Tek Kullanımlık'))
                            ->boolean(),
                        TextEntry::make('user.full_name')
                            ->label(__('Kişiye Özel'))
                            ->state(fn (Coupon $record): ?string => $record->user !== null
                                ? CouponForm::customerLabel($record->user)
                                : null)
                            ->placeholder(__('Herkese açık'))
                            ->columnSpan(2),
                    ]),
                Section::make(__('Kullanım Raporu'))
                    ->description(__('Geri alınan kullanımlar (iptal edilen siparişler) sayılmaz; ciro ödenmiş ve iptal edilmemiş siparişlerin toplamıdır.'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('report_uses')
                            ->label(__('Kullanım'))
                            ->state(fn (Coupon $record): string => number_text(self::report($record)['uses'])),
                        TextEntry::make('report_discount')
                            ->label(__('Toplam İndirim'))
                            ->state(fn (Coupon $record): string => Display::money(self::report($record)['discount'])),
                        TextEntry::make('report_revenue')
                            ->label(__('Kuponlu Sipariş Cirosu'))
                            ->state(fn (Coupon $record): string => Display::money(self::report($record)['revenue'])),
                        TextEntry::make('report_average')
                            ->label(__('Sipariş Başına İndirim'))
                            ->state(fn (Coupon $record): string => self::report($record)['uses'] > 0
                                ? Display::money(intdiv(self::report($record)['discount'], self::report($record)['uses']))
                                : __('Yok')),
                    ]),
            ]);
    }

    /**
     * Uses, discount and revenue of the coupon's orders (kuruş), counted
     * once per request.
     *
     * @return array{uses: int, discount: int, revenue: int}
     */
    public static function report(Coupon $coupon): array
    {
        return once(function () use ($coupon): array {
            $live = $coupon->redemptions()->whereNull('reverted_at');

            return [
                'uses' => (clone $live)->count(),
                'discount' => (int) (clone $live)->sum('amount'),
                'revenue' => (int) Order::query()
                    ->whereIn('id', (clone $live)->select('order_id'))
                    ->whereNotIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Cancelled->value])
                    ->sum('grand_total'),
            ];
        });
    }
}
