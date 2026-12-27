<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'form' => [
        'email' => [
            'label' => 'E-posta Adresi',
        ],
        'password' => [
            'label' => 'Yeni Şifre',
        ],
        'password_confirmation' => [
            'label' => 'Yeni Şifreyi Onayla',
        ],
        'current_password' => [
            'label' => 'Güncel Şifre',
        ],
        'actions' => [
            'save' => [
                'label' => 'Değişiklikleri Kaydet',
            ],
        ],
    ],
    'multi_factor_authentication' => [
        'label' => 'İki Faktörlü Doğrulama (2FA)',
    ],
    'notifications' => [
        'email_change_verification_sent' => [
            'title' => 'E-posta Adresi Güncelleme İsteği Gönderildi',
            'body' => 'E-posta adresi güncelleme isteği :email adresine gönderildi. Lütfen güncellemeyi tamamlamak için e-posta adresinizi doğrulayın.',
        ],
        'saved' => [
            'title' => 'Kaydedildi.',
        ],
        'throttled' => [
            'title' => 'Çok Fazla İstek',
        ],
    ],
];
