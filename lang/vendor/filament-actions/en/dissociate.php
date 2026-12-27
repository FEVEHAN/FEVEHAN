<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'single' => [
        'notifications' => [
            'dissociated' => [
                'title' => 'Dissociated.',
            ],
        ],
    ],
    'multiple' => [
        'label' => 'Dissociate Selected',
        'modal' => [
            'heading' => 'Dissociate Selected :label',
        ],
        'notifications' => [
            'dissociated' => [
                'title' => 'Dissociated.',
            ],
        ],
    ],
];
