<?php

namespace Tests\Feature\Pages;

use App\Models\Setting;

/** Four shops in three cities, for the tests that need some: the shop itself starts with none. */
trait HasSampleShops
{
    private const SAMPLE_SHOPS = [
        ['key' => 'istanbul', 'name' => ['tr' => 'İstanbul', 'en' => 'Istanbul'], 'shops' => [
            ['name' => ['tr' => 'Moda Konsept Mağaza', 'en' => 'Moda Concept Store'], 'address' => 'Caferağa Mah. Moda Cad. No.: 40, Kadıköy',
                'hours' => ['tr' => 'Hafta içi 10:00–20:00', 'en' => 'Weekdays 10:00–20:00'], 'phone' => '+902160000000', 'phone_text' => '0216 000 00 00'],
            ['name' => ['tr' => 'Nişantaşı Ev Dekorasyon', 'en' => 'Nişantaşı Home Decor'], 'address' => 'Teşvikiye Mah. Abdi İpekçi Cad. No.: 12, Şişli',
                'hours' => ['tr' => 'Her gün 10:00–21:00', 'en' => 'Every day 10:00–21:00'], 'phone' => '+902120000000', 'phone_text' => '0212 000 00 00'],
        ]],
        ['key' => 'ankara', 'name' => ['tr' => 'Ankara', 'en' => 'Ankara'], 'shops' => [
            ['name' => ['tr' => 'Kavaklıdere Hediyelik', 'en' => 'Kavaklıdere Gifts'], 'address' => 'Kavaklıdere Mah. Tunalı Hilmi Cad. No.: 88, Çankaya',
                'hours' => ['tr' => 'Hafta içi 10:00–19:00', 'en' => 'Weekdays 10:00–19:00'], 'phone' => '+903120000000', 'phone_text' => '0312 000 00 00'],
        ]],
        ['key' => 'izmir', 'name' => ['tr' => 'İzmir', 'en' => 'Izmir'], 'shops' => [
            ['name' => ['tr' => 'Alsancak Atölye', 'en' => 'Alsancak Workshop'], 'address' => 'Alsancak Mah. Kıbrıs Şehitleri Cad. No.: 101, Konak',
                'hours' => ['tr' => 'Pazartesi hariç 11:00–20:00', 'en' => 'Every day except Monday 11:00–20:00'], 'phone' => '+902320000000', 'phone_text' => '0232 000 00 00'],
        ]],
    ];

    /** @return list<array<string, mixed>> */
    private function sampleShops(): array
    {
        return self::SAMPLE_SHOPS;
    }

    private function putSampleShops(): void
    {
        Setting::put('stockists', self::SAMPLE_SHOPS);
    }
}
