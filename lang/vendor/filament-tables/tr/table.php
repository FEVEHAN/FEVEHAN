<?php

/*
 * Filament tables, Turkish. Two things differ from the package: the selection line is worded as the design system
 * does (admin.html › Toplu İşlemler: the page's selection and the selection of everything the filters match are
 * two separate choices), and buttons, headings and options follow the shop's writing rules (title case;
 * 65-turkish-writing.md, 60-content-and-voice.md). Only the lines that differ are here.
 */
return [
    'column_manager' => [
        'actions' => [
            'apply' => [
                'label' => 'Sütunları Uygula',
            ],
            'move_up' => [
                'label' => ':column Sütununu Yukarı Taşı',
            ],
            'move_down' => [
                'label' => ':column Sütununu Aşağı Taşı',
            ],
            'reorder' => [
                'label' => 'Sütunu Yeniden Sırala',
            ],
        ],
    ],
    'columns' => [
        'text' => [
            'actions' => [
                'collapse_list' => ':count Kayıt Az Göster',
                'expand_list' => ':count Kayıt Daha Göster',
            ],
        ],
    ],
    'summary' => [
        'subheadings' => [
            'group' => ':group Özeti',
            'page' => 'Bu Sayfa',
        ],
    ],
    'actions' => [
        'disable_reordering' => [
            'label' => 'Sıralamayı Bitir',
        ],
        'enable_reordering' => [
            'label' => 'Kayıtları Sırala',
        ],
        'open_bulk_actions' => [
            'label' => 'Toplu İşlemler',
        ],
        'column_manager' => [
            'label' => 'Sütunları Göster/Gizle',
        ],
        'reorder_record' => [
            'label' => ':key Öğesini Yeniden Sırala',
        ],
        'move_record_up' => [
            'label' => ':label Öğesini Yukarı Taşı',
        ],
        'move_record_down' => [
            'label' => ':label Öğesini Aşağı Taşı',
        ],
        'toggle_record_content' => [
            'label' => ':key Öğesini Genişlet/Daralt',
        ],
    ],
    'filters' => [
        'actions' => [
            'apply' => [
                'label' => 'Filtreleri Uygula',
            ],
            'remove' => [
                'label' => 'Filtreyi Kaldır',
            ],
            'remove_all' => [
                'label' => 'Tüm Filtreleri Kaldır',
                'tooltip' => 'Tüm Filtreleri Kaldır',
            ],
        ],
        'indicator' => 'Aktif Filtreler',
        'trashed' => [
            'label' => 'Silinmiş Kayıtlar',
            'only_trashed' => 'Sadece Silinmiş Kayıtlar',
            'with_trashed' => 'Silinmiş Kayıtlarla Birlikte',
            'without_trashed' => 'Silinmiş Kayıtlar Olmadan',
        ],
    ],
    'grouping' => [
        'fields' => [
            'group' => [
                'label' => 'Şuna Göre Grupla',
            ],
            'direction' => [
                'label' => 'Grup Yönü',
            ],
        ],
    ],
    'sorting' => [
        'fields' => [
            'column' => [
                'label' => 'Şuna Göre Sırala',
            ],
            'direction' => [
                'label' => 'Sıralama Yönü',
            ],
        ],
    ],
    'selection_indicator' => [
        'actions' => [
            'select_all' => [
                'label' => 'Filtreye uyan :count kaydın tümünü seç',
            ],
            'deselect_all' => [
                'label' => 'Seçimi kaldır',
            ],
        ],
    ],
];
