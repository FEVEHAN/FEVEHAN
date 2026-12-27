<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'title' => 'E-posta Adresinizi Doğrulayın',
    'heading' => 'E-posta Adresinizi Doğrulayın',
    'notifications' => [
        'notification_resend_throttled' => [
            'title' => 'Çok Fazla Yeniden Gönderme Denemesi',
        ],
    ],
];
