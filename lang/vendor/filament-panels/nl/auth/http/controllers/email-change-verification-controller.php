<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'notifications' => [
        'rejected' => [
            'title' => 'E-mailadres kon niet worden gewijzigd',
            'body' => 'De wijziging van het e-mailadres kon niet worden voltooid. Probeer uw e-mailadres opnieuw te wijzigen.',
        ],
        'unavailable' => [
            'title' => 'Dat e-mailadres is niet meer beschikbaar.',
            'body' => 'Een ander account heeft het in gebruik genomen terwijl uw verificatielink nog openstond.',
        ],
    ],
];
