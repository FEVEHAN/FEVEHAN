<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Regenerate Recovery Codes',
    'modal' => [
        'heading' => 'Regenerate Authenticator App Recovery Codes',
        'form' => [
            'code' => [
                'label' => '6-Digit Code from the Authenticator App',
            ],
            'password' => [
                'label' => 'Current Password',
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Regenerate Recovery Codes',
            ],
        ],
    ],
    'notifications' => [
        'regenerated' => [
            'title' => 'New authenticator app recovery codes have been generated.',
        ],
    ],
    'show_new_recovery_codes' => [
        'modal' => [
            'heading' => 'New Recovery Codes',
        ],
    ],
];
