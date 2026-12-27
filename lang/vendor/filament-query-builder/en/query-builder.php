<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'label' => 'Query Builder',
    'form' => [
        'or_groups' => [
            'block' => [
                'label' => 'OR Condition',
            ],
        ],
    ],
    'operators' => [
        'is_filled' => [
            'label' => [
                'direct' => 'Is Filled',
                'inverse' => 'Is Blank',
            ],
        ],
        'boolean' => [
            'is_true' => [
                'label' => [
                    'direct' => 'Is True',
                    'inverse' => 'Is False',
                ],
            ],
        ],
        'date' => [
            'is_after' => [
                'label' => [
                    'direct' => 'Is After',
                    'inverse' => 'Is Not After',
                ],
            ],
            'is_before' => [
                'label' => [
                    'direct' => 'Is Before',
                    'inverse' => 'Is Not Before',
                ],
            ],
            'is_date' => [
                'label' => [
                    'direct' => 'Is Date',
                    'inverse' => 'Is Not Date',
                ],
            ],
            'is_month' => [
                'label' => [
                    'direct' => 'Is Month',
                    'inverse' => 'Is Not Month',
                ],
            ],
            'is_year' => [
                'label' => [
                    'direct' => 'Is Year',
                    'inverse' => 'Is Not Year',
                ],
            ],
            'presets' => [
                'past_decade' => 'Past Decade',
                'past_5_years' => 'Past 5 Years',
                'past_2_years' => 'Past 2 Years',
                'past_year' => 'Past Year',
                'past_6_months' => 'Past 6 Months',
                'past_quarter' => 'Past Quarter',
                'past_month' => 'Past Month',
                'past_2_weeks' => 'Past 2 Weeks',
                'past_week' => 'Past Week',
                'past_hour' => 'Past Hour',
                'past_minute' => 'Past Minute',
                'this_decade' => 'This Decade',
                'this_year' => 'This Year',
                'this_quarter' => 'This Quarter',
                'this_month' => 'This Month',
                'this_hour' => 'This Hour',
                'this_minute' => 'This Minute',
                'next_minute' => 'Next Minute',
                'next_hour' => 'Next Hour',
                'next_week' => 'Next Week',
                'next_2_weeks' => 'Next 2 Weeks',
                'next_month' => 'Next Month',
                'next_quarter' => 'Next Quarter',
                'next_6_months' => 'Next 6 Months',
                'next_year' => 'Next Year',
                'next_2_years' => 'Next 2 Years',
                'next_5_years' => 'Next 5 Years',
                'next_decade' => 'Next Decade',
            ],
            'form' => [
                'mode' => [
                    'label' => 'Date Type',
                    'options' => [
                        'absolute' => 'Specific Date',
                        'relative' => 'Rolling Window',
                    ],
                ],
                'preset' => [
                    'label' => 'Time Period',
                ],
                'relative_value' => [
                    'label' => 'How Many',
                ],
                'relative_unit' => [
                    'label' => 'Time Unit',
                ],
            ],
        ],
        'number' => [
            'equals' => [
                'label' => [
                    'inverse' => 'Does Not Equal',
                ],
            ],
            'is_max' => [
                'label' => [
                    'direct' => 'Is Maximum',
                    'inverse' => 'Is Greater Than',
                ],
            ],
            'is_min' => [
                'label' => [
                    'direct' => 'Is Minimum',
                    'inverse' => 'Is Less Than',
                ],
            ],
        ],
        'relationship' => [
            'equals' => [
                'label' => [
                    'inverse' => 'Does Not Have',
                ],
            ],
            'has_max' => [
                'label' => [
                    'direct' => 'Has Maximum',
                    'inverse' => 'Has More Than',
                ],
            ],
            'has_min' => [
                'label' => [
                    'direct' => 'Has Minimum',
                    'inverse' => 'Has Less Than',
                ],
            ],
            'is_empty' => [
                'label' => [
                    'direct' => 'Is Empty',
                    'inverse' => 'Is Not Empty',
                ],
            ],
            'is_related_to' => [
                'label' => [
                    'single' => [
                        'inverse' => 'Is Not',
                    ],
                    'multiple' => [
                        'inverse' => 'Does Not Contain',
                    ],
                ],
            ],
        ],
        'select' => [
            'is' => [
                'label' => [
                    'inverse' => 'Is Not',
                ],
            ],
        ],
        'text' => [
            'contains' => [
                'label' => [
                    'inverse' => 'Does Not Contain',
                ],
            ],
            'ends_with' => [
                'label' => [
                    'direct' => 'Ends With',
                    'inverse' => 'Does Not End With',
                ],
            ],
            'equals' => [
                'label' => [
                    'inverse' => 'Does Not Equal',
                ],
            ],
            'starts_with' => [
                'label' => [
                    'direct' => 'Starts With',
                    'inverse' => 'Does Not Start With',
                ],
            ],
        ],
    ],
    'actions' => [
        'add_rule' => [
            'label' => 'Add Rule',
        ],
    ],
];
