<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\SafetyNotices;
use App\Models\Setting;
use Illuminate\Http\Request;

/**
 * Product safety notices (design-system/src/pages_services.py › recalls;
 * decision 0097). The notices are the panel setting `recalls`:
 * {"open": [notice…], "past": [notice…]}; both are empty until a notice
 * is written there. A notice: title, product, risk, action
 * (each {"tr": …, "en": …} or one text) and its timeline, a list of
 * [stage, date text, state] where state is complete, current or null. Its
 * products, sold_from and sold_to say whom it concerns (SafetyNotices).
 */
class RecallsPage implements ContentPage
{
    /**
     * @var array{open: list<array<string, mixed>>, past: list<array<string, mixed>>}
     */
    public const DEFAULTS = [
        'open' => [],
        'past' => [],
    ];

    /**
     * @return array{open: list<array{id: string, title: string, facts: list<array{0: string, 1: string}>, timeline: list<array{0: string, 1: string, 2: ?string}>}>, past: list<array{id: string, title: string, facts: list<array{0: string, 1: string}>, timeline: list<array{0: string, 1: string, 2: ?string}>}>}
     */
    public function data(Request $request): array
    {
        $notices = Setting::get('recalls');
        $notices = is_array($notices) ? $notices + self::DEFAULTS : self::DEFAULTS;
        $open = array_values((array) $notices['open']);
        $past = array_values((array) $notices['past']);

        return [
            'open' => array_map($this->notice(...), $open),
            'past' => array_map($this->notice(...), $past),
        ];
    }

    /**
     * @param  array<string, mixed>  $notice
     * @return array{id: string, title: string, facts: list<array{0: string, 1: string}>, timeline: list<array{0: string, 1: string, 2: ?string}>}
     */
    private function notice(array $notice): array
    {
        return [
            'id' => 'rc-'.SafetyNotices::id($notice),
            'title' => $this->localized($notice['title'] ?? ''),
            'facts' => array_values(array_filter([
                [__('Ürün'), $this->localized($notice['product'] ?? '')],
                [__('Satış Tarihi'), SafetyNotices::soldText($notice)],
                [__('Risk'), $this->localized($notice['risk'] ?? '')],
                [__('Ne yaptık?'), $this->localized($notice['action'] ?? '')],
            ], fn (array $fact): bool => $fact[1] !== '')),
            'timeline' => array_map(fn (array $stage): array => [
                $this->localized($stage[0] ?? ''),
                $this->localized($stage[1] ?? ''),
                $stage[2] ?? null,
            ], array_values((array) ($notice['timeline'] ?? []))),
        ];
    }

    private function localized(mixed $value): string
    {
        return SafetyNotices::text($value);
    }
}
