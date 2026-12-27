<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'single' => [
        'label' => 'Kalıcı Olarak Sil',
        'modal' => [
            'heading' => ':label Kalıcı Olarak Sil',
            'actions' => [
                'delete' => [
                    'label' => 'Kalıcı Olarak Sil',
                ],
            ],
        ],
        'notifications' => [
            'deleted' => [
                'title' => 'Kayıt kalıcı olarak silindi.',
            ],
        ],
    ],
    'multiple' => [
        'label' => 'Seçiliyi Kalıcı Olarak Sil',
        'modal' => [
            'heading' => ':label Seçiliyi Kalıcı Olarak Sil',
            'actions' => [
                'delete' => [
                    'label' => 'Kalıcı Olarak Sil',
                ],
            ],
        ],
        'notifications' => [
            'deleted' => [
                'title' => 'Kayıtlar kalıcı olarak silindi.',
            ],
            'deleted_partial' => [
                'title' => ':total kayıttan :count kayıt kalıcı olarak silindi.',
            ],
            'deleted_none' => [
                'title' => 'Kayıtlar kalıcı olarak silinemedi.',
            ],
        ],
    ],
];
