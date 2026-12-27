<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Blog\Blog;
use App\Domain\Content\CompanyAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * About (pages_content.py › about): the words are ServicePageTexts' (İçerik ›
 * Kurumsal Sayfalar) with these tokens; the workshop's people (the blog
 * author's members, the founder first), how many scent notes there are,
 * the company's registered details (config('shop.company')) and the
 * AboutPage JSON-LD of the organisation.
 */
class AboutPage implements ContentPage
{
    public function __construct(private Blog $blog) {}

    /**
     * @return array{team: Collection<int, array{name: string, role: string, text: string, initials: string}>, founder: array{name: string, role: string, text: string, initials: string}|null, tokens: array<string, ?string>, company: array<string, mixed>, aboutLd: array<string, mixed>}
     */
    public function data(Request $request): array
    {
        $team = $this->blog->team();
        $company = (array) config('shop.company');
        $founded = (int) config('shop.company.founded', 2025);

        $noteCount = $this->blog->noteCount();
        $district = trim((string) Str::of((string) ($company['address'] ?? ''))->after(',')->before('/'));
        $cutoff = time_text((string) config('shop.cutoff_hour'));

        return [
            'team' => $team,
            'founder' => $team->first(),
            'tokens' => [
                'year' => (string) $founded,
                'year_suffix' => tr_suffix((string) $founded),
                'founding' => $district !== '' ? $founded.', '.$district : (string) $founded,
                'team' => $team->isNotEmpty() ? number_text($team->count()) : null,
                'people' => $team->isNotEmpty() ? trans_choice(trans()->has(':count kişi@count') ? ':count kişi@count' : ':count kişi', $team->count(), ['count' => number_text($team->count())]) : null,
                'notes' => number_text($noteCount),
                'time' => $cutoff,
                'time_suffix' => tr_suffix($cutoff, 'dative'),
            ],
            'company' => $company,
            'aboutLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'AboutPage',
                'name' => __('Hakkımızda'),
                'url' => route('about'),
                'mainEntity' => array_filter([
                    '@type' => 'Organization',
                    '@id' => shop_url('/').'#organization',
                    'name' => config('shop.brand'),
                    'legalName' => $company['legal'] ?? null,
                    'url' => shop_url('/'),
                    'address' => CompanyAddress::schema(),
                    'foundingDate' => (string) $founded,
                    'numberOfEmployees' => $team->isNotEmpty() ? ['@type' => 'QuantitativeValue', 'value' => $team->count()] : null,
                ]),
            ],
        ];
    }
}
