<?php

namespace App\Domain\Content\Pages;

use Illuminate\Http\Request;

/**
 * Instalments (design-system/src/pages_services.py › installments; decision
 * 0097): the card programmes with their instalment counts and a worked
 * example. The programmes, the counts at the cash price, the banks' interest
 * per count and the example amount come from config('shop.installments');
 * the example's monthly and total amounts are computed from them.
 */
class InstallmentsPage implements ContentPage
{
    /**
     * Used until config/shop.php has an `installments` entry: counts at the
     * cash price, the highest count, interest added to the total per count
     * (percent), the example amount (kuruş) and the card programmes.
     *
     * @var array{free: list<int>, max: int, rates: array<int, float|int>, example: int, programs: list<array{name: string, free: list<int>, extra: list<int>}>}
     */
    public const DEFAULTS = [
        'free' => [2, 3],
        'max' => 9,
        'rates' => [1 => 0, 2 => 0, 3 => 0, 6 => 6.0, 9 => 9.3],
        'example' => 125000,
        'programs' => [
            ['name' => 'Bonus', 'free' => [2, 3], 'extra' => [6, 9]],
            ['name' => 'World', 'free' => [2, 3], 'extra' => [6, 9]],
            ['name' => 'Maximum', 'free' => [2, 3], 'extra' => [6]],
            ['name' => 'Axess', 'free' => [2, 3], 'extra' => [6]],
            ['name' => 'CardFinans', 'free' => [2, 3], 'extra' => [6]],
            ['name' => 'Paraf', 'free' => [2, 3], 'extra' => [6]],
        ],
    ];

    /**
     * @return array{tiles: list<array{0: string, 1: string}>, programs: list<list<string>>, example: int, plan: list<list<string>>}
     */
    public function data(Request $request): array
    {
        $settings = array_replace(self::DEFAULTS, (array) config('shop.installments', []), $this->checkoutPlans());
        $programs = array_values((array) $settings['programs']);
        $free = array_values((array) $settings['free']);

        return [
            'tiles' => [
                [__('Peşin Fiyatına'), $this->counts([min($free), max($free)], '–')],
                [__('En Fazla'), $this->counts([(int) $settings['max']])],
                [__('Kart Programı'), trans_choice(':count program', count($programs), ['count' => number_text(count($programs))])],
                [__('Banka Kartında'), __('Tek çekim')],
            ],
            'programs' => array_map(fn (array $program): array => [
                (string) $program['name'],
                $this->counts((array) $program['free']),
                $this->counts((array) $program['extra']),
                $this->counts([max([...(array) $program['free'], ...(array) $program['extra']])]),
            ], $programs),
            'example' => (int) $settings['example'],
            'plan' => $this->plan((int) $settings['example'], (array) $settings['rates']),
        ];
    }

    /**
     * The plans the checkout offers (config/payments.php › installments, the
     * single source): counts at the cash price, the highest count, interest.
     *
     * @return array{free?: list<int>, max?: int, rates?: array<int, float>}
     */
    private function checkoutPlans(): array
    {
        $rates = array_map('floatval', (array) config('payments.installments', []));

        if ($rates === []) {
            return [];
        }

        $free = array_values(array_filter(array_keys($rates), fn (int $count): bool => $count > 1 && $rates[$count] === 0.0));

        return array_filter([
            'free' => $free,
            'max' => max(array_keys($rates)),
            'rates' => $rates,
        ]);
    }

    /**
     * Instalment counts as the table writes them: "2, 3 taksit", "2–3 taksit".
     *
     * @param  array<int, int>  $counts
     */
    private function counts(array $counts, string $separator = ', '): string
    {
        $counts = array_values(array_unique(array_map('intval', $counts)));

        return __(':counts taksit', ['counts' => implode($separator, array_map(fn (int $count): string => number_text($count), $counts))]);
    }

    /**
     * The worked example: each count with its monthly payment and total;
     * the total carries the bank's interest, the monthly amount is the total
     * divided by the count, both rounded to the kuruş.
     *
     * @param  array<int, float|int>  $rates
     * @return list<list<string>>
     */
    private function plan(int $amount, array $rates): array
    {
        ksort($rates);

        return array_values(array_map(function (int $count) use ($amount, $rates): array {
            $total = (int) round($amount * (1 + (float) $rates[$count] / 100));

            return [
                $count === 1 ? __('Tek Çekim') : __(':count Taksit', ['count' => number_text($count)]),
                money((int) round($total / $count)),
                money($total),
            ];
        }, array_keys($rates)));
    }
}
