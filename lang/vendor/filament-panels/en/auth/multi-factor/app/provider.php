<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'management_schema' => [
        'actions' => [
            'label' => 'Authenticator App',
        ],
    ],
    'login_form' => [
        'label' => 'Use a Code from Your Authenticator App',
        'code' => [
            'label' => '6-Digit Code from the Authenticator App',
            'actions' => [
                'use_recovery_code' => [
                    'label' => 'Use a Recovery Code Instead',
                ],
            ],
        ],
        'recovery_code' => [
            'label' => 'Recovery Code',
        ],
    ],
];
