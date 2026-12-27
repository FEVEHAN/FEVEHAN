<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'notifications' => [
        'rejected' => [
            'title' => 'L’adresse e-mail n’a pas pu être modifiée',
            'body' => 'Le changement d’adresse e-mail n’a pas pu aboutir. Veuillez réessayer de modifier votre adresse e-mail.',
        ],
        'unavailable' => [
            'title' => 'Cette adresse e-mail n’est plus disponible.',
            'body' => 'Un autre compte l’a prise pendant que votre lien de vérification était en attente.',
        ],
    ],
];
