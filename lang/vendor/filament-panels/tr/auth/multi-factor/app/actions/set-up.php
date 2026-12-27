<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'modal' => [
        'heading' => 'Doğrulama Uygulaması Kur',
        'content' => [
            'text_code' => [
                'messages' => [
                    'copied' => 'Kopyalandı.',
                ],
            ],
        ],
        'form' => [
            'password' => [
                'label' => 'Mevcut Şifre',
            ],
            'code' => [
                'label' => 'Doğrulama Uygulamasındaki 6 Haneli Kod',
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Doğrulama Uygulamasını Etkinleştir',
            ],
        ],
    ],
    'notifications' => [
        'enabled' => [
            'title' => 'Doğrulama uygulaması etkinleştirildi.',
        ],
    ],
];
