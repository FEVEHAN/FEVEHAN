<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'builder' => [
        'reordering' => [
            'item' => 'Blok',
            'position' => ':label, positie :position van :count',
            'moved' => ':label verplaatst naar positie :position van :count',
        ],
    ],
    'checkbox_list' => [
        'required_description' => 'Selecteer ten minste één optie.',
    ],
    'color_picker' => [
        'panel_label' => 'Kleurkiezer',
    ],
    'date_time_picker' => [
        'month_select' => [
            'label' => 'Maand',
        ],
        'year_input' => [
            'label' => 'Jaar',
        ],
        'hour_input' => [
            'label' => 'Uur',
        ],
        'minute_input' => [
            'label' => 'Minuut',
        ],
        'second_input' => [
            'label' => 'Seconde',
        ],
    ],
    'file_upload' => [
        'placeholder' => 'Geen bestanden geüpload',
        'actions' => [
            'download' => [
                'label' => 'Downloaden',
            ],
            'open' => [
                'label' => 'In nieuw tabblad openen',
            ],
        ],
        'editor' => [
            'label' => 'Afbeeldingseditor',
        ],
    ],
    'key_value' => [
        'actions' => [
            'move_down' => [
                'label' => 'Omlaag verplaatsen',
            ],
            'move_up' => [
                'label' => 'Omhoog verplaatsen',
            ],
        ],
        'columns' => [
            'actions' => [
                'label' => 'Acties',
            ],
            'reorder' => [
                'label' => 'Volgorde wijzigen',
            ],
        ],
        'reordering' => [
            'row' => 'Rij',
            'position' => ':label, positie :position van :count',
            'moved' => ':label verplaatst naar positie :position van :count',
        ],
    ],
    'repeater' => [
        'reordering' => [
            'item' => 'Item',
            'position' => ':label, positie :position van :count',
            'moved' => ':label verplaatst naar positie :position van :count',
        ],
        'columns' => [
            'actions' => [
                'label' => 'Acties',
            ],
            'reorder' => [
                'label' => 'Volgorde wijzigen',
            ],
        ],
    ],
    'rich_editor' => [
        'actions' => [
            'close_panel' => [
                'label' => 'Paneel sluiten',
            ],
            'text_color' => [
                'modal' => [
                    'form' => [
                        'color' => [
                            'options' => [
                                'slate' => 'Leisteen',
                                'gray' => 'Grijs',
                                'zinc' => 'Zink',
                                'neutral' => 'Neutraal',
                                'stone' => 'Steen',
                                'mauve' => 'Mauve',
                                'olive' => 'Olijf',
                                'mist' => 'Mist',
                                'taupe' => 'Taupe',
                                'red' => 'Rood',
                                'orange' => 'Oranje',
                                'amber' => 'Amber',
                                'yellow' => 'Geel',
                                'lime' => 'Limoen',
                                'green' => 'Groen',
                                'emerald' => 'Smaragd',
                                'teal' => 'Blauwgroen',
                                'cyan' => 'Cyaan',
                                'sky' => 'Hemelsblauw',
                                'blue' => 'Blauw',
                                'indigo' => 'Indigo',
                                'violet' => 'Violet',
                                'purple' => 'Paars',
                                'fuchsia' => 'Fuchsia',
                                'pink' => 'Roze',
                                'rose' => 'Rozenrood',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => [
                    'label' => 'Blok verwijderen',
                ],
                'edit' => [
                    'label' => 'Blok bewerken',
                ],
            ],
            'no_search_results_message' => 'Geen blokken gevonden voor uw zoekopdracht.',
            'search_label' => 'Blokken zoeken',
            'search_prompt' => 'Blokken zoeken',
        ],
        'toolbar' => [
            'label' => 'Werkbalk van de editor',
        ],
    ],
    'select' => [
        'actions' => [
            'clear' => [
                'label' => 'Selectie wissen',
            ],
            'remove_option' => [
                'label' => ':label verwijderen',
            ],
        ],
        'error_message' => 'De opties konden niet worden geladen. Probeer het opnieuw.',
        'required_description' => 'Selecteer een optie.',
        'search_label' => 'Zoeken',
    ],
    'tags_input' => [
        'tag_added' => 'Toegevoegd: :tag',
        'tag_removed' => 'Verwijderd: :tag',
    ],
    'toggle_buttons' => [
        'required_description' => 'Selecteer ten minste één optie.',
    ],
];
