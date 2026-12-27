<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Sorgu Oluşturucu',
    'operators' => [
        'date' => [
            'is_after' => [
                'label' => [
                    'inverse' => 'Sonra Değil',
                ],
            ],
            'is_before' => [
                'label' => [
                    'inverse' => 'Önce Değil',
                ],
            ],
            'is_date' => [
                'label' => [
                    'inverse' => 'Tarih Değildir',
                ],
            ],
            'is_month' => [
                'label' => [
                    'inverse' => 'Ay Değildir',
                ],
            ],
            'is_year' => [
                'label' => [
                    'inverse' => 'Yıl Değildir',
                ],
            ],
            'presets' => [
                'past_decade' => 'Geçtiğimiz 10 Yıl',
                'past_5_years' => 'Geçtiğimiz 5 Yıl',
                'past_2_years' => 'Geçtiğimiz 2 Yıl',
                'past_year' => 'Geçtiğimiz Yıl',
                'past_6_months' => 'Geçtiğimiz 6 Ay',
                'past_quarter' => 'Geçtiğimiz Çeyrek',
                'past_month' => 'Geçtiğimiz Ay',
                'past_2_weeks' => 'Geçtiğimiz 2 Hafta',
                'past_week' => 'Geçtiğimiz Hafta',
                'past_hour' => 'Geçtiğimiz Saat',
                'past_minute' => 'Geçtiğimiz Dakika',
                'this_decade' => 'Bu 10 Yıl',
                'this_year' => 'Bu Yıl',
                'this_quarter' => 'Bu Çeyrek',
                'this_month' => 'Bu Ay',
                'this_hour' => 'Bu Saat',
                'this_minute' => 'Bu Dakika',
                'next_minute' => 'Gelecek Dakika',
                'next_hour' => 'Gelecek Saat',
                'next_week' => 'Gelecek Hafta',
                'next_2_weeks' => 'Gelecek 2 Hafta',
                'next_month' => 'Gelecek Ay',
                'next_quarter' => 'Gelecek Çeyrek',
                'next_6_months' => 'Gelecek 6 Ay',
                'next_year' => 'Gelecek Yıl',
                'next_2_years' => 'Gelecek 2 Yıl',
                'next_5_years' => 'Gelecek 5 Yıl',
                'next_decade' => 'Gelecek 10 Yıl',
            ],
            'form' => [
                'mode' => [
                    'label' => 'Tarih Türü',
                    'options' => [
                        'absolute' => 'Belirli Tarih',
                        'relative' => 'Dinamik Zaman Aralığı',
                    ],
                ],
                'preset' => [
                    'label' => 'Zaman Aralığı',
                ],
                'relative_unit' => [
                    'label' => 'Zaman Birimi',
                ],
                'tense' => [
                    'label' => 'Zaman Yönü',
                ],
            ],
        ],
        'number' => [
            'equals' => [
                'label' => [
                    'inverse' => 'Eşit Değildir',
                ],
            ],
        ],
        'relationship' => [
            'equals' => [
                'label' => [
                    'inverse' => 'Sahip Değil',
                ],
            ],
            'has_max' => [
                'label' => [
                    'direct' => 'En Fazla',
                    'inverse' => 'Daha Fazla',
                ],
            ],
            'has_min' => [
                'label' => [
                    'direct' => 'En Az',
                    'inverse' => 'Daha Az',
                ],
            ],
            'is_empty' => [
                'label' => [
                    'inverse' => 'Boş Değil',
                ],
            ],
            'is_related_to' => [
                'label' => [
                    'single' => [
                        'inverse' => 'Eşit Değildir',
                    ],
                ],
            ],
        ],
        'select' => [
            'is' => [
                'label' => [
                    'inverse' => 'Eşit Değildir',
                ],
            ],
        ],
        'text' => [
            'ends_with' => [
                'label' => [
                    'direct' => 'Şununla Biter',
                    'inverse' => 'Şununla Bitmez',
                ],
            ],
            'equals' => [
                'label' => [
                    'inverse' => 'Eşit Değildir',
                ],
            ],
            'starts_with' => [
                'label' => [
                    'direct' => 'Şununla Başlar',
                    'inverse' => 'Şununla Başlamaz',
                ],
            ],
        ],
    ],
    'actions' => [
        'add_rule' => [
            'label' => 'Kural Ekle',
        ],
        'add_rule_group' => [
            'label' => 'Kural Grubu Ekle',
        ],
    ],
];
