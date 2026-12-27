<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Dışa Aktar: :label',
    'modal' => [
        'heading' => 'Dışa Aktar: :label',
        'form' => [
            'columns' => [
                'form' => [
                    'is_enabled' => [
                        'label' => ':column Etkin',
                    ],
                    'label' => [
                        'label' => ':column Etiketi',
                    ],
                ],
                'actions' => [
                    'select_all' => [
                        'label' => 'Tümünü Seç',
                    ],
                    'deselect_all' => [
                        'label' => 'Tüm Seçimleri Kaldır',
                    ],
                ],
            ],
        ],
        'actions' => [
            'export' => [
                'label' => 'Dışa Aktar',
            ],
        ],
    ],
    'notifications' => [
        'completed' => [
            'title' => 'Dışa Aktarım Tamamlandı',
            'actions' => [
                'download_csv' => [
                    'label' => '.csv Olarak İndir',
                ],
                'download_xlsx' => [
                    'label' => '.xlsx Olarak İndir',
                ],
            ],
        ],
        'max_rows' => [
            'title' => 'Maksimum Satır Sayısı Aşıldı',
        ],
        'no_columns' => [
            'title' => 'Hiçbir Sütun Seçilmedi',
        ],
        'started' => [
            'title' => 'Dışa Aktarım Başladı',
        ],
    ],
];
