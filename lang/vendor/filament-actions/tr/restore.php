<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'single' => [
        'label' => 'Geri Yükle',
        'modal' => [
            'heading' => ':label Geri Yükle',
            'actions' => [
                'restore' => [
                    'label' => 'Geri Yükle',
                ],
            ],
        ],
        'notifications' => [
            'restored' => [
                'title' => 'Kayıt geri yüklendi.',
            ],
        ],
    ],
    'multiple' => [
        'label' => 'Seçileni Geri Yükle',
        'modal' => [
            'heading' => ':label Seçileni Geri Yükle',
            'actions' => [
                'restore' => [
                    'label' => 'Geri Yükle',
                ],
            ],
        ],
        'notifications' => [
            'restored' => [
                'title' => 'Kayıtlar geri yüklendi.',
            ],
            'restored_partial' => [
                'title' => ':total kayıttan :count kayıt geri yüklendi.',
            ],
            'restored_none' => [
                'title' => 'Kayıtlar geri yüklenemedi.',
            ],
        ],
    ],
];
