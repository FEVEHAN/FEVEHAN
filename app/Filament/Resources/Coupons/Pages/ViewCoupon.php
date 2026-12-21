<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Filament\Resources\Coupons\CouponActions;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Support\Trash;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCoupon extends ViewRecord
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            CouponActions::assign(),
            CouponActions::toggle(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}
