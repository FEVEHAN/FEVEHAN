<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'heading' => 'Giriş Yap',
    'form' => [
        'email' => [
            'label' => 'E-posta Adresi',
        ],
        'remember' => [
            'label' => 'Beni Hatırla',
        ],
        'actions' => [
            'authenticate' => [
                'label' => 'Giriş Yap',
            ],
        ],
    ],
    'multi_factor' => [
        'heading' => 'Kimliğinizi Doğrulayın',
        'form' => [
            'actions' => [
                'authenticate' => [
                    'label' => 'Girişi Doğrula',
                ],
            ],
        ],
    ],
    'notifications' => [
        'throttled' => [
            'title' => 'Çok Fazla Giriş Denemesi',
        ],
    ],
    'title' => 'Giriş Yap',
];
