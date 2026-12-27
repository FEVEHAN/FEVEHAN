<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Kurtarma Kodlarını Yeniden Oluştur',
    'modal' => [
        'heading' => 'Kurtarma Kodlarını Yeniden Oluştur',
        'form' => [
            'code' => [
                'label' => 'Doğrulama Uygulamasındaki 6 Haneli Kod',
            ],
            'password' => [
                'label' => 'Mevcut Şifre',
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Kodları Yeniden Oluştur',
            ],
        ],
    ],
    'notifications' => [
        'regenerated' => [
            'title' => 'Yeni kurtarma kodları oluşturuldu.',
        ],
    ],
    'show_new_recovery_codes' => [
        'modal' => [
            'heading' => 'Yeni Kodlar',
        ],
    ],
];
