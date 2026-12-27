<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'form' => [
        'or_groups' => [
            'group' => [
                'label' => 'Groupe',
            ],
            'block' => [
                'picker_group' => 'Logique',
            ],
        ],
    ],
    'max_rules_reached_tooltip' => 'Vous avez atteint le maximum de :count règles.',
    'operators' => [
        'date' => [
            'unit_labels' => [
                'second' => 'Secondes',
                'minute' => 'Minutes',
                'hour' => 'Heures',
                'day' => 'Jours',
                'week' => 'Semaines',
                'month' => 'Mois',
                'quarter' => 'Trimestres',
                'year' => 'Années',
            ],
            'presets' => [
                'past_decade' => 'Décennie passée',
                'past_5_years' => '5 dernières années',
                'past_2_years' => '2 dernières années',
                'past_year' => 'Année passée',
                'past_6_months' => '6 derniers mois',
                'past_quarter' => 'Trimestre passé',
                'past_month' => 'Mois passé',
                'past_2_weeks' => '2 dernières semaines',
                'past_week' => 'Semaine passée',
                'past_hour' => 'Heure passée',
                'past_minute' => 'Minute passée',
                'this_decade' => 'Cette décennie',
                'this_year' => 'Cette année',
                'this_quarter' => 'Ce trimestre',
                'this_month' => 'Ce mois-ci',
                'today' => 'Aujourd’hui',
                'this_hour' => 'Cette heure',
                'this_minute' => 'Cette minute',
                'next_minute' => 'Minute suivante',
                'next_hour' => 'Heure suivante',
                'next_week' => 'Semaine prochaine',
                'next_2_weeks' => '2 prochaines semaines',
                'next_month' => 'Mois prochain',
                'next_quarter' => 'Trimestre prochain',
                'next_6_months' => '6 prochains mois',
                'next_year' => 'Année prochaine',
                'next_2_years' => '2 prochaines années',
                'next_5_years' => '5 prochaines années',
                'next_decade' => 'Décennie prochaine',
                'custom' => 'Personnalisé',
            ],
            'form' => [
                'mode' => [
                    'label' => 'Type de date',
                    'options' => [
                        'absolute' => 'Date précise',
                        'relative' => 'Période glissante',
                    ],
                ],
                'preset' => [
                    'label' => 'Période',
                ],
                'relative_value' => [
                    'label' => 'Combien',
                ],
                'relative_unit' => [
                    'label' => 'Unité de temps',
                ],
                'tense' => [
                    'label' => 'Temps',
                    'options' => [
                        'past' => 'Passé',
                        'future' => 'Futur',
                    ],
                ],
            ],
        ],
    ],
];
