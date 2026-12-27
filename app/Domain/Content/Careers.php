<?php

namespace App\Domain\Content;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Open positions (pages_info.py › careers): the panel keeps them in the
 * setting "careers.jobs" (a list of the rows below, texts as {tr, en});
 * until it does, the design system's three positions. A position is shown
 * until the end of its valid_through day (Europe/Istanbul) and carries
 * its schema.org JobPosting. Applications go by e-mail to
 * config('shop.company.careers') with the title as subject (<x-job>).
 */
final class Careers
{
    /**
     * @var list<array{id: string, title: array<string, string>, employment: array<string, string>, employment_type: string, location: array<string, string>, start: array<string, string>, description: array<string, string>, posted: string, valid_through: string}>
     */
    public const JOBS = [
        [
            'id' => 'mum-uretim',
            'title' => ['tr' => 'Mum Üretim Sorumlusu', 'en' => 'Candle Production Lead', 'de' => 'Leitung Kerzenproduktion', 'nl' => 'Verantwoordelijke kaarsenproductie', 'fr' => 'Responsable de la production de bougies'],
            'employment' => ['tr' => 'Tam Zamanlı', 'en' => 'Full-time', 'de' => 'Vollzeit', 'nl' => 'Voltijds', 'fr' => 'Temps plein'],
            'employment_type' => 'FULL_TIME',
            'location' => ['tr' => 'İstanbul, atölye', 'en' => 'Istanbul, workshop', 'de' => 'Istanbul, Atelier', 'nl' => 'Istanbul, atelier', 'fr' => 'Istanbul, atelier'],
            'start' => ['tr' => 'Ocak 2027', 'en' => 'January 2027', 'de' => 'Januar 2027', 'nl' => 'Januari 2027', 'fr' => 'Janvier 2027'],
            'description' => ['tr' => 'Döküm, fitil ve kalite kontrol; küçük partilerle üretim planı.', 'en' => 'Pouring, wicks and quality control; planning production in small batches.', 'de' => 'Gießen, Dochte und Qualitätskontrolle; Produktionsplanung in kleinen Chargen.', 'nl' => 'Gieten, lonten en kwaliteitscontrole; productieplanning in kleine batches.', 'fr' => 'Coulage, mèches et contrôle qualité ; planification de la production en petits lots.'],
            'posted' => '2026-12-01',
            'valid_through' => '2027-01-15',
        ],
        [
            'id' => 'musteri-deneyimi',
            'title' => ['tr' => 'Müşteri Deneyimi Uzmanı', 'en' => 'Customer Experience Specialist', 'de' => 'Spezialist für Kundenerlebnis', 'nl' => 'Specialist klantbeleving', 'fr' => 'Spécialiste de l’expérience client'],
            'employment' => ['tr' => 'Tam Zamanlı', 'en' => 'Full-time', 'de' => 'Vollzeit', 'nl' => 'Voltijds', 'fr' => 'Temps plein'],
            'employment_type' => 'FULL_TIME',
            'location' => ['tr' => 'İstanbul, hibrit', 'en' => 'Istanbul, hybrid', 'de' => 'Istanbul, hybrid', 'nl' => 'Istanbul, hybride', 'fr' => 'Istanbul, hybride'],
            'start' => ['tr' => 'Hemen', 'en' => 'Immediately', 'de' => 'Ab sofort', 'nl' => 'Per direct', 'fr' => 'Immédiatement'],
            'description' => ['tr' => 'E-posta, telefon ve WhatsApp’tan gelen sorulara yanıt; iade süreci.', 'en' => 'Answering questions by email, phone and WhatsApp; the returns process.', 'de' => 'Beantwortung von Fragen per E-Mail, Telefon und WhatsApp; Abwicklung von Rückgaben.', 'nl' => 'Vragen beantwoorden via e-mail, telefoon en WhatsApp; het retourproces.', 'fr' => 'Réponse aux questions par e-mail, téléphone et WhatsApp ; gestion des retours.'],
            'posted' => '2026-12-05',
            'valid_through' => '2027-01-31',
        ],
        [
            'id' => 'paketleme-yilbasi',
            'title' => ['tr' => 'Paketleme ve Sevkiyat (Yılbaşı Dönemi)', 'en' => 'Packing and Shipping (New Year Season)', 'de' => 'Verpackung und Versand (Neujahrssaison)', 'nl' => 'Inpakken en verzenden (nieuwjaarsperiode)', 'fr' => 'Emballage et expédition (période du Nouvel An)'],
            'employment' => ['tr' => 'Geçici, Aralık–Ocak', 'en' => 'Temporary, December–January', 'de' => 'Befristet, Dezember–Januar', 'nl' => 'Tijdelijk, december–januari', 'fr' => 'Temporaire, décembre–janvier'],
            'employment_type' => 'TEMPORARY',
            'location' => ['tr' => 'İstanbul, atölye', 'en' => 'Istanbul, workshop', 'de' => 'Istanbul, Atelier', 'nl' => 'Istanbul, atelier', 'fr' => 'Istanbul, atelier'],
            'start' => ['tr' => 'Hemen', 'en' => 'Immediately', 'de' => 'Ab sofort', 'nl' => 'Per direct', 'fr' => 'Immédiatement'],
            'description' => ['tr' => 'Hediye paketleme ve kargo hazırlığı.', 'en' => 'Gift wrapping and getting parcels ready to ship.', 'de' => 'Geschenke verpacken und Pakete versandfertig machen.', 'nl' => 'Cadeaus inpakken en pakketten verzendklaar maken.', 'fr' => 'Emballage cadeau et préparation des colis à expédier.'],
            'posted' => '2026-11-20',
            'valid_through' => '2026-12-31',
        ],
    ];

    /**
     * The positions still open, in the page's language.
     *
     * @return Collection<int, array{id: string, title: string, employment: string, employment_type: string, location: string, start: string, description: string, posted: string, valid_through: CarbonImmutable}>
     */
    public function open(): Collection
    {
        $locale = app()->getLocale();
        $timezone = (string) config('app.timezone', 'Europe/Istanbul');
        $text = fn (mixed $value): string => is_array($value) ? (string) ($value[$locale] ?? $value['tr'] ?? reset($value) ?: '') : (string) $value;

        return collect((array) Setting::get('careers.jobs', self::JOBS))
            ->filter(fn (mixed $job): bool => is_array($job) && filled($job['title'] ?? null) && filled($job['valid_through'] ?? null))
            ->map(fn (array $job): array => [
                'id' => (string) ($job['id'] ?? ''),
                'title' => $text($job['title']),
                'employment' => $text($job['employment'] ?? ''),
                'employment_type' => (string) ($job['employment_type'] ?? 'FULL_TIME'),
                'location' => $text($job['location'] ?? ''),
                'start' => $text($job['start'] ?? ''),
                'description' => $text($job['description'] ?? ''),
                'posted' => (string) ($job['posted'] ?? ''),
                'valid_through' => CarbonImmutable::parse((string) $job['valid_through'], $timezone)->endOfDay(),
            ])
            ->filter(fn (array $job): bool => $job['valid_through']->isFuture())
            ->values();
    }

    /**
     * schema.org JobPosting of a position.
     *
     * @param  array{title: string, employment_type: string, description: string, posted: string, valid_through: CarbonImmutable}  $job
     * @return array<string, mixed>
     */
    public static function jsonLd(array $job): array
    {
        $company = (array) config('shop.company');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $job['title'],
            'description' => '<p>'.e($job['description']).'</p>',
            'datePosted' => $job['posted'] ?: null,
            'validThrough' => $job['valid_through']->setMicrosecond(0)->toIso8601String(),
            'employmentType' => $job['employment_type'],
            'hiringOrganization' => ['@type' => 'Organization', 'name' => $company['legal'] ?? config('shop.brand')],
            'jobLocation' => [
                '@type' => 'Place',
                'address' => CompanyAddress::schema(),
            ],
            'directApply' => false,
        ], fn (mixed $value): bool => $value !== null);
    }
}
