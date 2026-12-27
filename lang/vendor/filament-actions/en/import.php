<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'modal' => [
        'actions' => [
            'download_example' => [
                'label' => 'Download Example CSV File',
            ],
        ],
    ],
    'notifications' => [
        'completed' => [
            'title' => 'Import Completed',
            'actions' => [
                'download_failed_rows_csv' => [
                    'label' => 'Download Information About the Failed Row|Download Information About the Failed Rows',
                ],
            ],
        ],
        'max_rows' => [
            'title' => 'Uploaded CSV File Is Too Large',
        ],
        'started' => [
            'title' => 'Import Started',
        ],
    ],
];
