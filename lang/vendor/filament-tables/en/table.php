<?php

/*
 * Filament tables, English. Two things differ from the package: the selection line is worded as the design system
 * does (admin.html › Toplu İşlemler: the page's selection and the selection of everything the filters match are
 * two separate choices), and buttons, headings and options follow the shop's writing rules (title case;
 * 65-turkish-writing.md, 60-content-and-voice.md). Only the lines that differ are here.
 */
return [
    'column_manager' => [
        'actions' => [
            'apply' => [
                'label' => 'Apply Columns',
            ],
            'move_up' => [
                'label' => 'Move :column Up',
            ],
            'move_down' => [
                'label' => 'Move :column Down',
            ],
            'reorder' => [
                'label' => 'Reorder Column',
            ],
        ],
    ],
    'columns' => [
        'text' => [
            'actions' => [
                'collapse_list' => 'Show :count Less',
                'expand_list' => 'Show :count More',
            ],
        ],
    ],
    'summary' => [
        'subheadings' => [
            'group' => ':group Summary',
            'page' => 'This Page',
        ],
    ],
    'actions' => [
        'disable_reordering' => [
            'label' => 'Finish Reordering Records',
        ],
        'enable_reordering' => [
            'label' => 'Reorder Records',
        ],
        'reorder_record' => [
            'label' => 'Reorder Item :key',
        ],
        'move_record_up' => [
            'label' => 'Move :label Up',
        ],
        'move_record_down' => [
            'label' => 'Move :label Down',
        ],
        'open_bulk_actions' => [
            'label' => 'Bulk Actions',
        ],
        'column_manager' => [
            'label' => 'Column Manager',
        ],
        'toggle_record_content' => [
            'label' => 'Expand/Collapse Item :key',
        ],
    ],
    'filters' => [
        'actions' => [
            'apply' => [
                'label' => 'Apply Filters',
            ],
            'remove' => [
                'label' => 'Remove Filter',
            ],
            'remove_all' => [
                'label' => 'Remove All Filters',
                'tooltip' => 'Remove All Filters',
            ],
        ],
        'indicator' => 'Active Filters',
        'trashed' => [
            'label' => 'Deleted Records',
            'only_trashed' => 'Only Deleted Records',
            'with_trashed' => 'With Deleted Records',
            'without_trashed' => 'Without Deleted Records',
        ],
    ],
    'grouping' => [
        'fields' => [
            'group' => [
                'label' => 'Group By',
            ],
            'direction' => [
                'label' => 'Group Direction',
            ],
        ],
    ],
    'sorting' => [
        'fields' => [
            'column' => [
                'label' => 'Sort By',
            ],
            'direction' => [
                'label' => 'Sort Direction',
            ],
        ],
    ],
    'selection_indicator' => [
        'actions' => [
            'select_all' => [
                'label' => 'Select all :count records that match the filters',
            ],
            'deselect_all' => [
                'label' => 'Clear selection',
            ],
        ],
    ],
];
