<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Events\CouponAssigned;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Coupons\Schemas\CouponForm;
use App\Filament\Support\CreatesInSteps;
use App\Models\Coupon;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;

class CreateCoupon extends CreateRecord
{
    use CreatesInSteps;

    protected static string $resource = CouponResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CouponForm::normalize($data);
    }

    /** A personal coupon is announced to its customer (coupon-assigned; the listener checks the consent). */
    protected function afterCreate(): void
    {
        /** @var Coupon $coupon */
        $coupon = $this->getRecord();

        if ($coupon->user_id === null) {
            return;
        }

        $user = User::query()->find($coupon->user_id);

        if ($user !== null) {
            CouponAssigned::dispatch($coupon, $user);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    /** @return array<string, Component> */
    protected function formParts(): array
    {
        return CouponForm::parts();
    }
}
