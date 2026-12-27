<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Set Up',
    'modal' => [
        'heading' => 'Set Up Authenticator App',
        'content' => [
            'text_code' => [
                'messages' => [
                    'copied' => 'Copied.',
                ],
            ],
        ],
        'form' => [
            'password' => [
                'label' => 'Current Password',
            ],
            'code' => [
                'label' => '6-Digit Code from the Authenticator App',
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Enable Authenticator App',
            ],
        ],
    ],
    'notifications' => [
        'enabled' => [
            'title' => 'Authenticator app has been enabled.',
        ],
    ],
];
