<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'single' => [
        'label' => 'Force Delete',
        'modal' => [
            'heading' => 'Force Delete :label',
        ],
        'notifications' => [
            'deleted' => [
                'title' => 'Deleted.',
            ],
        ],
    ],
    'multiple' => [
        'label' => 'Force Delete Selected',
        'modal' => [
            'heading' => 'Force Delete Selected :label',
        ],
        'notifications' => [
            'deleted' => [
                'title' => 'Deleted.',
            ],
            'deleted_partial' => [
                'title' => 'Deleted :count of :total.',
            ],
            'deleted_none' => [
                'title' => 'Failed to delete.',
            ],
        ],
    ],
];
