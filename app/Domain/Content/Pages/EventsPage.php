<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\ResolvesPackages;
use App\Domain\Content\Pages\Concerns\ShowsFormOutcome;
use App\Http\Requests\Forms\EventsRequest;
use Illuminate\Http\Request;

/**
 * Weddings and events (design-system/src/pages_services.py › events;
 * decision 0097): the packages with their price per unit, the label in
 * three styles, the calendar backwards from the day, the quote form (the
 * earliest day it accepts is today plus the workshop's lead time).
 */
class EventsPage implements ContentPage
{
    use ResolvesPackages, ShowsFormOutcome;

    /** The setting the panel changes the packages with. */
    public const SETTING = 'events_packages';

    /**
     * The packages: the form's value, the title and eyebrow (translation
     * keys), the price per unit in kuruş, what is in it, featured.
     *
     * @var list<array{value: string, id: string, title: string, eyebrow: string, price: int, items: list<string>, featured: bool}>
     */
    public const PACKAGES = [
        ['value' => 'mini', 'id' => 'ev-mini', 'title' => 'Mini Mum', 'eyebrow' => 'Konuk Hediyesi', 'price' => 24000,
            'items' => ['90 g mum, 20 saat yanar', 'Kişiye özel etiket', 'Kraft kutu ve kurdele'], 'featured' => false],
        ['value' => 'match', 'id' => 'ev-match', 'title' => 'Mum ve Kibrit', 'eyebrow' => 'En Çok Tercih Edilen', 'price' => 29000,
            'items' => ['90 g mum ve uzun kibrit', 'Kişiye özel etiket ve not kartı', 'Beyaz kutu, saten kurdele'], 'featured' => true],
        ['value' => 'diffuser', 'id' => 'ev-diffuser', 'title' => 'Mini Difüzör', 'eyebrow' => 'Ateşsiz Seçenek', 'price' => 32000,
            'items' => ['50 ml difüzör, 3 hafta kokar', 'Kişiye özel etiket', 'Kraft kutu ve kurdele'], 'featured' => false],
    ];

    /**
     * The packages as the panel left them, in the page's language.
     *
     * @return list<array{value: string, id: string, title: string, eyebrow: string, price: int, items: list<string>, featured: bool}>
     */
    public static function packages(): array
    {
        return self::resolvePackages(self::PACKAGES, self::SETTING);
    }

    /** The package chosen when the form opens: the most chosen one. */
    public const DEFAULT_PACKAGE = 'match';

    /** @return array<string, mixed> */
    public function data(Request $request): array
    {
        return [
            'packages' => self::packages(),
            'defaultPackage' => self::DEFAULT_PACKAGE,
            'earliestDate' => EventsRequest::earliestDate(),
            'eventTypes' => [
                'wedding' => __('Düğün ve Nikâh'),
                'engagement' => __('Nişan ve Söz'),
                'baby' => __('Doğum ve Baby Shower'),
                'corporate' => __('Şirket Etkinliği'),
                'other' => __('Diğer'),
            ],
            'fields' => ['name', 'email', 'phone', 'phone_country', 'event_type', 'quantity', 'event_date', 'package', 'event_note'],
            ...$this->formOutcomeKind($request),
        ];
    }
}
