<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'notifications' => [
        'blocked' => [
            'title' => 'E-posta Adresi Güncelleme İsteği Engellendi',
            'body' => 'Başarılı bir şekilde e-posta adresinizin :email olarak güncellenme isteğini engellediniz. Eğer bu isteği siz yapmadıysanız lütfen bizimle iletişime geçin.',
        ],
        'failed' => [
            'title' => 'E-posta Adresi Güncelleme İsteği Engellenirken Bir Hata Oluştu',
            'body' => 'Ne yazık ki, e-posta adresinizin :email olarak güncellenme isteğini engelleme işleminiz başarısız oldu, siz engelleyemeden e-posta adresi onaylandı. Eğer bu isteği siz yapmadıysanız lütfen bizimle iletişime geçin.',
        ],
    ],
];
