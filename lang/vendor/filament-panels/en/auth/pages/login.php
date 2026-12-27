<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'title' => 'Sign In',
    'heading' => 'Sign In',
    'form' => [
        'email' => [
            'label' => 'Email Address',
        ],
        'remember' => [
            'label' => 'Remember Me',
        ],
        'actions' => [
            'authenticate' => [
                'label' => 'Sign In',
            ],
        ],
    ],
    'multi_factor' => [
        'heading' => 'Verify Your Identity',
        'form' => [
            'actions' => [
                'authenticate' => [
                    'label' => 'Confirm Sign In',
                ],
            ],
        ],
    ],
    'notifications' => [
        'throttled' => [
            'title' => 'Too Many Login Attempts',
        ],
    ],
];
