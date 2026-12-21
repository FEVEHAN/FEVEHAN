<?php

namespace App\Filament\Resources\Coupons;

use App\Enums\CouponSource;
use App\Events\CouponAssigned;
use App\Filament\Resources\Coupons\Schemas\CouponForm;
use App\Models\Coupon;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * The coupon actions shared by the table and the view page
 * (docs/40-blueprints/coupons.md › Eylemler).
 */
final class CouponActions
{
    /**
     * “Kişiye Tanımla”: a personal copy of a public coupon for one customer
     * (KIS15 → KIS15-7Q2M), then CouponAssigned. The public code itself is
     * never locked to one person.
     */
    public static function assign(): Action
    {
        return Action::make('assign')
            ->label(__('Kişiye Tanımla'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalHeading(__('Kuponu Kişiye Tanımla'))
            ->modalDescription(__('Müşteriye bu kuponun koşullarıyla kendine özel bir kod tanımlanır ve e-postayla bildirilir.'))
            ->modalSubmitActionLabel(__('Tanımla'))
            ->schema([
                CouponForm::customerSelect('user_id')->required(),
            ])
            ->visible(fn (Coupon $record): bool => $record->user_id === null && CouponResource::allows('assign'))
            ->authorize(fn (): bool => CouponResource::allows('assign'))
            ->action(function (array $data, Coupon $record): void {
                $user = User::query()->customers()->findOrFail($data['user_id']);
                $personal = self::personalCopy($record, $user);

                CouponAssigned::dispatch($personal, $user);

                Notification::make()
                    ->success()
                    ->title(__(':code kodu :name için tanımlandı.', ['code' => $personal->code, 'name' => $user->full_name]))
                    ->send();
            });
    }

    /** “Etkinleştir” / “Pasifleştir”. */
    public static function toggle(): Action
    {
        return Action::make('toggle')
            ->label(fn (Coupon $record): string => $record->is_active ? __('Pasifleştir') : __('Etkinleştir'))
            ->icon(fn (Coupon $record): Heroicon => $record->is_active ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedPlayCircle)
            ->color(fn (Coupon $record): string => $record->is_active ? 'warning' : 'success')
            ->requiresConfirmation()
            ->modalHeading(fn (Coupon $record): string => $record->is_active ? __('Kuponu Pasifleştir') : __('Kuponu Etkinleştir'))
            ->modalDescription(fn (Coupon $record): string => $record->is_active
                ? __('Kod sepette artık kabul edilmez; kullanılmış siparişler etkilenmez.')
                : __('Kod, tarih ve kullanım koşulları uygunsa yeniden kabul edilir.'))
            ->visible(fn (): bool => CouponResource::allows('toggle'))
            ->authorize(fn (): bool => CouponResource::allows('toggle'))
            ->action(function (Coupon $record): void {
                $record->forceFill(['is_active' => ! $record->is_active])->save();

                Notification::make()
                    ->success()
                    ->title($record->is_active ? __('Kupon etkinleştirildi.') : __('Kupon pasifleştirildi.'))
                    ->send();
            });
    }

    /** The customer's own coupon with the template's conditions, usable as often as one person may. */
    public static function personalCopy(Coupon $template, User $user): Coupon
    {
        return DB::transaction(function () use ($template, $user): Coupon {
            $limit = $template->per_user_limit ?? 1;

            $coupon = $template->fresh()->replicate(['code', 'used_count', 'user_id', 'order_id', 'usage_limit', 'per_user_limit', 'source']);
            $coupon->forceFill([
                'code' => self::personalCode($template->code),
                'used_count' => 0,
                'user_id' => $user->getKey(),
                'usage_limit' => $limit,
                'per_user_limit' => $limit,
                'source' => CouponSource::Manual,
                'is_active' => true,
            ])->save();

            return $coupon;
        });
    }

    /** KIS15 → KIS15-7Q2M (no look-alike characters), unique. */
    private static function personalCode(string $base): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $base = mb_substr($base, 0, 35);

        do {
            $suffix = implode('', array_map(fn (): string => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 4)));
            $code = $base.'-'.$suffix;
        } while (Coupon::query()->forCode($code)->exists());

        return $code;
    }
}
