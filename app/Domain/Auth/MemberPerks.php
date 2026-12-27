<?php

namespace App\Domain\Auth;

/**
 * What an account gives (pages_account.member_perks): the aside of the
 * sign-in and register pages. The numbers come from config('loyalty')
 * (the points rules' one source), never typed into the copy.
 */
final class MemberPerks
{
    /**
     * Value-list items: [icon, title, text].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function items(): array
    {
        $tiers = array_values((array) config('loyalty.tiers', []));
        $first = $tiers[0] ?? ['rate' => 1, 'birthday' => 0];
        $second = $tiers[1] ?? $first;
        $third = $tiers[2] ?? $second;
        $rate = (float) ($first['rate'] ?? 1);
        $silver = __((string) ($second['name'] ?? ''));
        $gold = __((string) ($third['name'] ?? ''));

        return [
            ['award', __('Her Siparişte Puan'), __("Her 10\u{00A0}TL’ye :points; :silver ve :gold:at daha fazlası. 100 puan :value.", [
                'points' => trans_choice(':rate puan', $rate, ['rate' => number_text($rate, fmod($rate, 1.0) == 0.0 ? 0 : 1)]),
                'silver' => $silver,
                'gold' => $gold,
                'at' => tr_suffix($gold),
                'value' => money(100 * (int) config('loyalty.point_value')),
            ])],
            ['truck', __('Sipariş ve İade Tek Yerde'), __('Kargo takibi, fatura ve iki adımda ücretsiz iade.')],
            ['card', __('Bir Dakikada Ödeme'), __('Kayıtlı adres ve kartla; kart numaranız bizde tutulmaz.')],
            ['gift', __('Doğum Günü Hediyesi'), trans_choice('{1} Doğum gününüzde :first puan; :silver:at1 :second, :gold:at2 :third.|[0,*] Doğum gününüzde :first puan; :silver:at1 :second, :gold:at2 :third.', (int) ($first['birthday'] ?? 0), [
                'first' => number_text((int) ($first['birthday'] ?? 0)),
                'second' => number_text((int) ($second['birthday'] ?? 0)),
                'third' => number_text((int) ($third['birthday'] ?? 0)),
                'silver' => $silver,
                'gold' => $gold,
                'at1' => tr_suffix($silver),
                'at2' => tr_suffix($gold),
            ])],
        ];
    }
}
