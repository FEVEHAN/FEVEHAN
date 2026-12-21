<?php

namespace App\Domain\Content\Pages;

use App\Models\Page;
use Illuminate\Http\Request;

/**
 * An umbrella page of legal texts (“Sözleşmelerimiz”, “Politikalarımız”):
 * the open texts of its group as cards, in HelpPage::LEGAL's order, each
 * with the title, the line under it and the version written in the panel.
 */
abstract class LegalHub implements ContentPage
{
    /** @return list<string> the group's texts, by route name */
    abstract protected function keys(): array;

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $records = Page::query()->published()->whereIn('key', $this->keys())->get()->keyBy('key');

        return [
            'documents' => collect(HelpPage::LEGAL)
                ->only(array_intersect($this->keys(), Page::openLegalKeys()))
                ->map(function (string $title, string $name) use ($records): array {
                    $page = $records->get($name);

                    return [
                        'title' => (string) ($page?->title ?: __($title)),
                        'text' => (string) ($page?->lead ?: $page?->description),
                        'version' => (string) $page?->version,
                        'href' => route($name),
                    ];
                })
                ->values()
                ->all(),
        ];
    }
}
