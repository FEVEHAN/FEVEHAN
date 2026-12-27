<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'skip_to_content' => [
        'label' => 'İçeriğe Atla',
    ],
    'actions' => [
        'billing' => [
            'label' => 'Aboneliği Yönet',
        ],
        'logout' => [
            'label' => 'Oturumu Kapat',
        ],
        'open_database_notifications' => [
            'label' => 'Bildirimleri Aç',
        ],
        'open_user_menu' => [
            'label' => 'Kullanıcı Menüsü',
        ],
        'sidebar' => [
            'collapse' => [
                'label' => 'Kenar Çubuğunu Daralt',
            ],
            'expand' => [
                'label' => 'Kenar Çubuğunu Genişlet',
            ],
        ],
        'theme_switcher' => [
            'dark' => [
                'label' => 'Koyu Tema',
            ],
            'light' => [
                'label' => 'Açık Tema',
            ],
            'system' => [
                'label' => 'Sistem Varsayılanı',
            ],
        ],
    ],
    'navigation' => [
        'label' => 'Yan Menü',
    ],
    'topbar' => [
        'label' => 'Üst Çubuk',
    ],
    'tenant_menu' => [
        'search_field' => [
            'label' => 'Kiracı Araması',
        ],
    ],
];
