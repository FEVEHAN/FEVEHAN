<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'modal' => [
        'form' => [
            'code' => [
                'actions' => [
                    'resend' => [
                        'notifications' => [
                            'throttled' => [
                                'title' => 'Trop de demandes de renvoi. Veuillez patienter avant de demander un nouveau code.',
                            ],
                        ],
                    ],
                ],
                'messages' => [
                    'rate_limited' => 'Trop de tentatives. Veuillez réessayer plus tard.',
                ],
            ],
        ],
    ],
];
