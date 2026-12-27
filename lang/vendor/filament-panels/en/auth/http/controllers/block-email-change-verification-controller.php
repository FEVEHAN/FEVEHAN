<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'notifications' => [
        'blocked' => [
            'title' => 'Email Address Change Blocked',
        ],
        'failed' => [
            'title' => 'Failed to Block Email Address Change',
        ],
    ],
];
