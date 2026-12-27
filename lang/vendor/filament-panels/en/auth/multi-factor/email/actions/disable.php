<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Turn Off',
    'modal' => [
        'heading' => 'Disable Email Verification Codes',
        'form' => [
            'code' => [
                'label' => '6-Digit Code We Sent You by Email',
                'actions' => [
                    'resend' => [
                        'label' => 'Send a New Code by Email',
                        'notifications' => [
                            'resent' => [
                                'title' => 'We\'ve sent you a new code by email.',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Disable Email Verification Codes',
            ],
        ],
    ],
    'notifications' => [
        'disabled' => [
            'title' => 'Email verification codes have been disabled.',
        ],
    ],
];
