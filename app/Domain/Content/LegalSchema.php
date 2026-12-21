<?php

namespace App\Domain\Content;

use App\Models\Page;

/**
 * Structured data of a policy or an agreement: the page (WebPage) and the
 * document on it (DigitalDocument) with its kind, version, state and date,
 * published by the shop. schema.org has no type of its own for a policy or
 * a contract, so the kind is said in genre. Only what the page shows is
 * stated: a version below 1.0 is a draft here too.
 */
final class LegalSchema
{
    /** @return array<string, mixed> */
    public static function for(string $key, string $title, ?string $description, ?Page $page): array
    {
        $site = rtrim(shop_url('/'), '/');
        $url = shop_url((string) parse_url(route($key), PHP_URL_PATH));
        $modified = ($page?->effective_at ?? $page?->updated_at)?->format('Y-m-d');
        $version = filled($page?->version) ? (string) $page->version : null;
        $publisher = ['@type' => 'Organization', '@id' => $site.'/#organization', 'name' => config('shop.brand'), 'url' => $site.'/'];

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            '@id' => $url.'#webpage',
            'url' => $url,
            'name' => $title,
            'description' => $description,
            'inLanguage' => app()->getLocale(),
            'dateModified' => $modified,
            'isPartOf' => ['@type' => 'WebSite', '@id' => $site.'/#website', 'name' => config('shop.brand'), 'url' => $site.'/'],
            'publisher' => $publisher,
            'mainEntity' => array_filter([
                '@type' => 'DigitalDocument',
                '@id' => $url.'#document',
                'name' => $title,
                'genre' => self::kind($key),
                'inLanguage' => app()->getLocale(),
                'version' => $version,
                'creativeWorkStatus' => $version === null ? null : ((float) $version < 1 ? 'Draft' : 'Published'),
                'dateModified' => $modified,
                'publisher' => ['@id' => $site.'/#organization'],
            ]),
        ]);
    }

    /** "Sözleşme" or "Politika". */
    public static function kind(string $key): string
    {
        return in_array($key, Page::AGREEMENTS, true) ? __('Sözleşme') : __('Politika');
    }

    /**
     * The breadcrumb's middle step: the umbrella page of the text's group.
     *
     * @return array{0: string, 1: string}
     */
    public static function crumb(string $key): array
    {
        return in_array($key, Page::AGREEMENTS, true)
            ? [__('Sözleşmelerimiz'), route('agreements')]
            : [__('Politikalarımız'), route('policies')];
    }
}
