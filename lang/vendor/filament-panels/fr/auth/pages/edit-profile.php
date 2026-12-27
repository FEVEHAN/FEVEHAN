<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'notifications' => [
        'throttled' => [
            'title' => 'Trop de requêtes. Veuillez réessayer dans :seconds secondes.',
            'body' => 'Veuillez réessayer dans :seconds secondes.',
        ],
    ],
];
