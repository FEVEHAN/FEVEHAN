<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\ResolvesPackages;
use App\Domain\Content\Pages\Concerns\ShowsFormOutcome;
use Illuminate\Http\Request;

/**
 * Space scenting (design-system/src/pages_services.py › space_scenting;
 * decision 0097): who it is for, how we work, the packages by floor area
 * (monthly, VAT included; the largest is quoted after the survey), the
 * safety documents, then the call for a survey (contact form, WhatsApp).
 */
class SpaceScentingPage implements ContentPage
{
    use ResolvesPackages, ShowsFormOutcome;

    /** The setting the panel changes the packages with. */
    public const SETTING = 'space_packages';

    /**
     * The packages: id, title, eyebrow and lines (translation keys), the
     * monthly price in kuruş (null: quoted after the survey), featured.
     *
     * @var list<array{id: string, title: string, eyebrow: string, price: int|null, items: list<string>, featured: bool}>
     */
    public const PACKAGES = [
        ['id' => 'ss-small', 'title' => 'Küçük Alan', 'eyebrow' => 'Butik, Klinik', 'price' => 240000,
            'items' => ['150 m²’ye kadar', '1 duvar tipi cihaz', 'Ayda bir dolum ve bakım', '2 koku arasında seçim'], 'featured' => false],
        ['id' => 'ss-medium', 'title' => 'Orta Alan', 'eyebrow' => 'Mağaza, Ofis', 'price' => 590000,
            'items' => ['150–500 m²', '2–3 cihaz, saat ayarlı', 'Ayda bir dolum ve bakım', 'Mekâna özel koku denemesi'], 'featured' => true],
        ['id' => 'ss-large', 'title' => 'Büyük Alan', 'eyebrow' => 'Otel, AVM', 'price' => null,
            'items' => ['500 m² üzeri', 'Havalandırmaya bağlı sistem', 'İki haftada bir kontrol', 'Markanıza özel koku'], 'featured' => false],
    ];

    /**
     * The packages as the panel left them, in the page's language.
     *
     * @return list<array{id: string, title: string, eyebrow: string, price: int|null, items: list<string>, featured: bool}>
     */
    public static function packages(): array
    {
        return self::resolvePackages(self::PACKAGES, self::SETTING);
    }

    /** @return array<string, mixed> */
    public function data(Request $request): array
    {
        return [
            'packages' => self::packages(),
            'surveyUrl' => route('contact', ['topic' => 'corporate']),
            ...$this->formOutcomeKind($request),
        ];
    }
}
