<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'builder' => [
        'actions' => [
            'add' => [
                'label' => ':Label Listesine Ekle',
                'modal' => [
                    'heading' => ':Label Listesine Ekle',
                ],
            ],
            'add_between' => [
                'label' => 'Bloklar Arasına Ekle',
                'modal' => [
                    'heading' => ':Label Listesine Ekle',
                ],
            ],
            'edit' => [
                'modal' => [
                    'heading' => 'Bloğu Düzenle',
                    'actions' => [
                        'save' => [
                            'label' => 'Değişiklikleri Kaydet',
                        ],
                    ],
                ],
            ],
            'move_down' => [
                'label' => 'Aşağı Taşı',
            ],
            'move_up' => [
                'label' => 'Yukarı Taşı',
            ],
            'collapse_all' => [
                'label' => 'Tümünü Daralt',
            ],
            'expand_all' => [
                'label' => 'Tümünü Genişlet',
            ],
        ],
    ],
    'color_picker' => [
        'panel_label' => 'Renk Seçici',
    ],
    'checkbox_list' => [
        'actions' => [
            'deselect_all' => [
                'label' => 'Tüm Seçimi Kaldır',
            ],
            'select_all' => [
                'label' => 'Tümünü Seç',
            ],
        ],
    ],
    'file_upload' => [
        'actions' => [
            'open' => [
                'label' => 'Yeni Sekmede Aç',
            ],
        ],
        'editor' => [
            'label' => 'Görsel Düzenleyici',
            'actions' => [
                'drag_crop' => [
                    'label' => 'Sürükleme Modu "Kırpma"',
                ],
                'drag_move' => [
                    'label' => 'Sürükleme Modu "Taşıma"',
                ],
                'flip_horizontal' => [
                    'label' => 'Görüntüyü Yatay Olarak Çevir',
                ],
                'flip_vertical' => [
                    'label' => 'Görüntüyü Dikey Olarak Çevir',
                ],
                'move_down' => [
                    'label' => 'Görüntüyü Aşağı Taşı',
                ],
                'move_left' => [
                    'label' => 'Görüntüyü Sola Taşı',
                ],
                'move_right' => [
                    'label' => 'Görüntüyü Sağa Taşı',
                ],
                'move_up' => [
                    'label' => 'Görüntüyü Yukarı Taşı',
                ],
                'rotate_left' => [
                    'label' => 'Görüntüyü Sola Döndür',
                ],
                'rotate_right' => [
                    'label' => 'Görüntüyü Sağa Döndür',
                ],
                'set_aspect_ratio' => [
                    'label' => 'En Boy Oranını :ratio Olarak Ayarla',
                ],
                'zoom_100' => [
                    'label' => 'Görüntüyü %100 Yakınlaştır',
                ],
            ],
            'aspect_ratios' => [
                'label' => 'En Boy Oranı',
            ],
        ],
    ],
    'key_value' => [
        'actions' => [
            'add' => [
                'label' => 'Satır Ekle',
            ],
            'delete' => [
                'label' => 'Satır Sil',
            ],
            'move_down' => [
                'label' => 'Aşağı Taşı',
            ],
            'move_up' => [
                'label' => 'Yukarı Taşı',
            ],
            'reorder' => [
                'label' => 'Satır Sırala',
            ],
        ],
        'columns' => [
            'reorder' => [
                'label' => 'Yeniden Sırala',
            ],
        ],
    ],
    'markdown_editor' => [
        'tools' => [
            'attach_files' => 'Dosya Ekle',
            'code_block' => 'Kod Bloğu',
            'ordered_list' => 'Numaralı Liste',
            'strike' => 'Üstü Çizili',
            'undo' => 'Geri Al',
        ],
    ],
    'repeater' => [
        'actions' => [
            'add' => [
                'label' => ':Label Listesine Ekle',
            ],
            'add_between' => [
                'label' => 'Arasına Yerleştir',
            ],
            'move_down' => [
                'label' => 'Aşağı Taşı',
            ],
            'move_up' => [
                'label' => 'Yukarı Taşı',
            ],
            'collapse_all' => [
                'label' => 'Tümünü Daralt',
            ],
            'expand_all' => [
                'label' => 'Tümünü Genişlet',
            ],
        ],
        'columns' => [
            'reorder' => [
                'label' => 'Yeniden Sırala',
            ],
        ],
    ],
    'rich_editor' => [
        'actions' => [
            'attach_files' => [
                'label' => 'Dosya Yükle',
                'modal' => [
                    'heading' => 'Dosya Yükle',
                    'form' => [
                        'file' => [
                            'label' => [
                                'existing' => 'Dosyayı Değiştir',
                            ],
                        ],
                        'alt' => [
                            'label' => [
                                'new' => 'Açıklama Metni',
                                'existing' => 'Açıklama Metnini Değiştir',
                            ],
                        ],
                    ],
                ],
            ],
            'close_panel' => [
                'label' => 'Paneli Kapat',
            ],
            'grid' => [
                'modal' => [
                    'form' => [
                        'preset' => [
                            'label' => 'Ön Ayar',
                        ],
                        'from_breakpoint' => [
                            'label' => 'Kesme Noktasından',
                            'options' => [
                                'xl' => 'Çok Büyük (xl)',
                                '2xl' => 'İki Kat Büyük (2xl)',
                            ],
                        ],
                        'is_asymmetric' => [
                            'label' => 'İki Asimetrik Sütun',
                        ],
                        'start_span' => [
                            'label' => 'Başlangıç Aralığı',
                        ],
                        'end_span' => [
                            'label' => 'Bitiş Aralığı',
                        ],
                    ],
                ],
            ],
            'link' => [
                'modal' => [
                    'form' => [
                        'should_open_in_new_tab' => [
                            'label' => 'Yeni Sekmede Aç',
                        ],
                    ],
                ],
            ],
            'text_color' => [
                'label' => 'Yazı Rengi',
                'modal' => [
                    'heading' => 'Yazı Rengi',
                    'form' => [
                        'color' => [
                            'options' => [
                                'slate' => 'Kayrak Grisi',
                                'olive' => 'Zeytin Yeşili',
                                'lime' => 'Misket Limonu',
                                'sky' => 'Gök Mavisi',
                            ],
                        ],
                        'custom_color' => [
                            'label' => 'Özel Renk',
                        ],
                    ],
                ],
            ],
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => [
                    'label' => 'Bloğu Sil',
                ],
                'edit' => [
                    'label' => 'Bloğu Düzenle',
                ],
            ],
            'search_label' => 'Blok Ara',
        ],
        'toolbar' => [
            'label' => 'Editör Araç Çubuğu',
        ],
        'tools' => [
            'align_center' => 'Ortaya Hizala',
            'align_end' => 'Sona Hizala',
            'align_justify' => 'İki Yana Yasla',
            'align_start' => 'Başa Hizala',
            'attach_files' => 'Dosya Ekle',
            'bullet_list' => 'Sırasız Liste',
            'clear_formatting' => 'Biçimlendirmeyi Temizle',
            'code_block' => 'Kod Bloğu',
            'h3' => 'Alt Başlık',
            'grid_delete' => 'Grid\'i Sil',
            'horizontal_rule' => 'Yatay Çizgi',
            'lead' => 'Öne Çıkan Metin',
            'merge_tags' => 'Birleşme Etiketleri',
            'ordered_list' => 'Sıralı Liste',
            'small' => 'Küçük Metin',
            'strike' => 'Üstü Çizili',
            'subscript' => 'Alt Simge',
            'superscript' => 'Üst Simge',
            'table_delete' => 'Tabloyu Sil',
            'table_add_column_before' => 'Öncesine Sütun Ekle',
            'table_add_column_after' => 'Sonrasına Sütun Ekle',
            'table_delete_column' => 'Sütunu Sil',
            'table_add_row_before' => 'Üstüne Satır Ekle',
            'table_add_row_after' => 'Altına Satır Ekle',
            'table_delete_row' => 'Satırı Sil',
            'table_merge_cells' => 'Hücreleri Birleştir',
            'table_split_cell' => 'Hücreyi Böl',
            'table_toggle_header_row' => 'Başlık Satırını Aç/Kapat',
            'table_toggle_header_cell' => 'Başlık Hücresini Aç/Kapat',
            'text_color' => 'Yazı Rengi',
            'underline' => 'Altı Çizili',
            'undo' => 'Geri Al',
        ],
    ],
    'select' => [
        'actions' => [
            'clear' => [
                'label' => 'Seçimi Temizle',
            ],
            'create_option' => [
                'modal' => [
                    'actions' => [
                        'create_another' => [
                            'label' => 'Oluştur & Yeni Oluştur',
                        ],
                    ],
                ],
            ],
            'remove_option' => [
                'label' => ':label Seçeneğini Kaldır',
            ],
        ],
    ],
    'text_input' => [
        'actions' => [
            'hide_password' => [
                'label' => 'Şifreyi Gizle',
            ],
            'show_password' => [
                'label' => 'Şifreyi Göster',
            ],
        ],
    ],
];
