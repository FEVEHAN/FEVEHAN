<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'form' => [
        'email' => [
            'label' => 'Email Address',
        ],
        'password' => [
            'label' => 'New Password',
        ],
        'password_confirmation' => [
            'label' => 'Confirm New Password',
        ],
        'current_password' => [
            'label' => 'Current Password',
        ],
        'actions' => [
            'save' => [
                'label' => 'Save Changes',
            ],
        ],
    ],
    'multi_factor_authentication' => [
        'label' => 'Two-Factor Authentication (2FA)',
    ],
    'notifications' => [
        'email_change_verification_sent' => [
            'title' => 'Email Address Change Request Sent',
        ],
        'saved' => [
            'title' => 'Saved.',
        ],
        'throttled' => [
            'title' => 'Too Many Requests',
        ],
    ],
];
