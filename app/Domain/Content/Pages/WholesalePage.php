<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\ShowsFormOutcome;
use Illuminate\Http\Request;

/**
 * Wholesale (design-system/src/pages_services.py › wholesale; decision
 * 0097): the terms as figures, why stock us, how an application goes,
 * then the application in numbered cards beside the requirements and
 * the wholesale address.
 */
class WholesalePage implements ContentPage
{
    use ShowsFormOutcome;

    /** @return array<string, mixed> */
    public function data(Request $request): array
    {
        return [
            'storeTypes' => [
                'concept' => __('Konsept Mağaza'),
                'home' => __('Ev ve Dekorasyon'),
                'gift' => __('Hediyelik'),
                'hotel' => __('Otel ve Spa'),
                'online' => __('Çevrim İçi Mağaza'),
            ],
            'wholesaleEmail' => (string) config('shop.company.wholesale', 'info@fevehan.com'),
            'fields' => ['company', 'tax_number', 'tax_office', 'store_type', 'website', 'name', 'email', 'phone', 'phone_country'],
            ...$this->formOutcomeKind($request),
        ];
    }
}
