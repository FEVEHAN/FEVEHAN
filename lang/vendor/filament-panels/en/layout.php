<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'skip_to_content' => [
        'label' => 'Skip to Content',
    ],
    'actions' => [
        'billing' => [
            'label' => 'Manage Subscription',
        ],
        'logout' => [
            'label' => 'Sign Out',
        ],
        'open_user_menu' => [
            'label' => 'User Menu',
        ],
        'sidebar' => [
            'collapse' => [
                'label' => 'Collapse Sidebar',
            ],
            'expand' => [
                'label' => 'Expand Sidebar',
            ],
        ],
        'theme_switcher' => [
            'dark' => [
                'label' => 'Enable Dark Theme',
            ],
            'light' => [
                'label' => 'Enable Light Theme',
            ],
            'system' => [
                'label' => 'Enable System Theme',
            ],
        ],
    ],
    'navigation' => [
        'label' => 'Sidebar Navigation',
    ],
    'tenant_menu' => [
        'search_field' => [
            'label' => 'Tenant Search',
        ],
    ],
];
