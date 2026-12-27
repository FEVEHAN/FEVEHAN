<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'İçe Aktar: :label',
    'modal' => [
        'heading' => 'İçe Aktar: :label',
        'actions' => [
            'download_example' => [
                'label' => 'Örnek CSV Dosyasını İndir',
            ],
            'import' => [
                'label' => 'İçe Aktar',
            ],
        ],
    ],
    'notifications' => [
        'completed' => [
            'title' => 'İçe Aktarım Tamamlandı',
            'actions' => [
                'download_failed_rows_csv' => [
                    'label' => 'Başarısız Satır Hakkında Bilgileri İndir|Başarısız Satırlar Hakkında Bilgileri İndir',
                ],
            ],
        ],
        'max_rows' => [
            'title' => 'Yüklenen Dosya Çok Büyük',
        ],
        'started' => [
            'title' => 'İçe Aktarım Başladı',
        ],
    ],
];
