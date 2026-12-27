<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'modal' => [
        'heading' => 'E-posta Doğrulama Kodlarını Devre Dışı Bırak',
        'form' => [
            'code' => [
                'label' => 'E-postayla Gelen 6 Haneli Kod',
                'actions' => [
                    'resend' => [
                        'label' => 'E-posta ile Yeni Kod Gönder',
                        'notifications' => [
                            'resent' => [
                                'title' => 'Size e-posta ile yeni bir kod gönderdik.',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'E-posta Doğrulama Kodlarını Devre Dışı Bırak',
            ],
        ],
    ],
    'notifications' => [
        'disabled' => [
            'title' => 'E-posta doğrulama kodları devre dışı bırakıldı.',
        ],
    ],
];
