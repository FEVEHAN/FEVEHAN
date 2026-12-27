<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'modal' => [
        'form' => [
            'columns' => [
                'actions' => [
                    'select_all' => [
                        'label' => 'Select All',
                    ],
                    'deselect_all' => [
                        'label' => 'Deselect All',
                    ],
                ],
                'form' => [
                    'is_enabled' => [
                        'label' => ':column Enabled',
                    ],
                    'label' => [
                        'label' => ':column Label',
                    ],
                ],
            ],
        ],
    ],
    'notifications' => [
        'completed' => [
            'title' => 'Export Completed',
        ],
        'max_rows' => [
            'title' => 'Export Is Too Large',
        ],
        'no_columns' => [
            'title' => 'No Columns Selected',
        ],
        'started' => [
            'title' => 'Export Started',
        ],
    ],
];
