<?php

/*
 * The package's own lines in the shop's writing rules (65-turkish-writing.md, 60-content-and-voice.md): buttons,
 * headings and field labels in title case; a notification that stands alone is a sentence, one with a body has
 * a heading. Only the lines that differ are here; Laravel lays this file over the package's.
 */

return [
    'builder' => [
        'actions' => [
            'add_between' => [
                'label' => 'Insert Between Blocks',
            ],
            'edit' => [
                'modal' => [
                    'heading' => 'Edit Block',
                    'actions' => [
                        'save' => [
                            'label' => 'Save Changes',
                        ],
                    ],
                ],
            ],
            'move_down' => [
                'label' => 'Move Down',
            ],
            'move_up' => [
                'label' => 'Move Up',
            ],
            'collapse_all' => [
                'label' => 'Collapse All',
            ],
            'expand_all' => [
                'label' => 'Expand All',
            ],
        ],
    ],
    'checkbox_list' => [
        'actions' => [
            'deselect_all' => [
                'label' => 'Deselect All',
            ],
            'select_all' => [
                'label' => 'Select All',
            ],
        ],
    ],
    'color_picker' => [
        'panel_label' => 'Color Picker',
    ],
    'file_upload' => [
        'actions' => [
            'open' => [
                'label' => 'Open in New Tab',
            ],
        ],
        'editor' => [
            'label' => 'Image Editor',
            'actions' => [
                'drag_crop' => [
                    'label' => 'Drag Mode "Crop"',
                ],
                'drag_move' => [
                    'label' => 'Drag Mode "Move"',
                ],
                'flip_horizontal' => [
                    'label' => 'Flip Image Horizontally',
                ],
                'flip_vertical' => [
                    'label' => 'Flip Image Vertically',
                ],
                'move_down' => [
                    'label' => 'Move Image Down',
                ],
                'move_left' => [
                    'label' => 'Move Image to Left',
                ],
                'move_right' => [
                    'label' => 'Move Image to Right',
                ],
                'move_up' => [
                    'label' => 'Move Image Up',
                ],
                'rotate_left' => [
                    'label' => 'Rotate Image to Left',
                ],
                'rotate_right' => [
                    'label' => 'Rotate Image to Right',
                ],
                'set_aspect_ratio' => [
                    'label' => 'Set Aspect Ratio to :ratio',
                ],
                'zoom_100' => [
                    'label' => 'Zoom Image to 100%',
                ],
                'zoom_in' => [
                    'label' => 'Zoom In',
                ],
                'zoom_out' => [
                    'label' => 'Zoom Out',
                ],
            ],
            'aspect_ratios' => [
                'label' => 'Aspect Ratios',
            ],
        ],
    ],
    'key_value' => [
        'actions' => [
            'add' => [
                'label' => 'Add Row',
            ],
            'delete' => [
                'label' => 'Delete Row',
            ],
            'move_down' => [
                'label' => 'Move Down',
            ],
            'move_up' => [
                'label' => 'Move Up',
            ],
            'reorder' => [
                'label' => 'Reorder Row',
            ],
        ],
    ],
    'markdown_editor' => [
        'tools' => [
            'attach_files' => 'Attach Files',
            'bullet_list' => 'Bullet List',
            'code_block' => 'Code Block',
            'ordered_list' => 'Numbered List',
        ],
    ],
    'repeater' => [
        'actions' => [
            'add_between' => [
                'label' => 'Insert Between',
            ],
            'move_down' => [
                'label' => 'Move Down',
            ],
            'move_up' => [
                'label' => 'Move Up',
            ],
            'collapse_all' => [
                'label' => 'Collapse All',
            ],
            'expand_all' => [
                'label' => 'Expand All',
            ],
        ],
    ],
    'rich_editor' => [
        'actions' => [
            'attach_files' => [
                'label' => 'Upload File',
                'modal' => [
                    'heading' => 'Upload File',
                    'form' => [
                        'file' => [
                            'label' => [
                                'existing' => 'Replace File',
                            ],
                        ],
                        'alt' => [
                            'label' => [
                                'new' => 'Alt Text',
                                'existing' => 'Change Alt Text',
                            ],
                        ],
                    ],
                ],
            ],
            'close_panel' => [
                'label' => 'Close Panel',
            ],
            'grid' => [
                'modal' => [
                    'form' => [
                        'from_breakpoint' => [
                            'label' => 'From Breakpoint',
                            'options' => [
                                'xl' => 'Extra Large',
                                '2xl' => 'Two Extra Large',
                            ],
                        ],
                        'is_asymmetric' => [
                            'label' => 'Two Asymmetric Columns',
                        ],
                        'start_span' => [
                            'label' => 'Start Span',
                        ],
                        'end_span' => [
                            'label' => 'End Span',
                        ],
                    ],
                ],
            ],
            'link' => [
                'modal' => [
                    'form' => [
                        'should_open_in_new_tab' => [
                            'label' => 'Open in New Tab',
                        ],
                    ],
                ],
            ],
            'text_color' => [
                'label' => 'Text Color',
                'modal' => [
                    'heading' => 'Text Color',
                    'form' => [
                        'custom_color' => [
                            'label' => 'Custom Color',
                        ],
                    ],
                ],
            ],
        ],
        'custom_blocks' => [
            'actions' => [
                'delete' => [
                    'label' => 'Delete Block',
                ],
                'edit' => [
                    'label' => 'Edit Block',
                ],
            ],
            'search_label' => 'Search Blocks',
        ],
        'toolbar' => [
            'label' => 'Editor Toolbar',
        ],
        'tools' => [
            'align_center' => 'Align Center',
            'align_end' => 'Align End',
            'align_justify' => 'Align Justify',
            'align_start' => 'Align Start',
            'attach_files' => 'Attach Files',
            'bullet_list' => 'Bullet List',
            'clear_formatting' => 'Clear Formatting',
            'code_block' => 'Code Block',
            'grid_delete' => 'Delete Grid',
            'horizontal_rule' => 'Horizontal Rule',
            'lead' => 'Lead Text',
            'merge_tags' => 'Merge Tags',
            'ordered_list' => 'Numbered List',
            'small' => 'Small Text',
            'table_delete' => 'Delete Table',
            'table_add_column_before' => 'Add Column Before',
            'table_add_column_after' => 'Add Column After',
            'table_delete_column' => 'Delete Column',
            'table_add_row_before' => 'Add Row Above',
            'table_add_row_after' => 'Add Row Below',
            'table_delete_row' => 'Delete Row',
            'table_merge_cells' => 'Merge Cells',
            'table_split_cell' => 'Split Cell',
            'table_toggle_header_row' => 'Toggle Header Row',
            'table_toggle_header_cell' => 'Toggle Header Cell',
            'text_color' => 'Text Color',
        ],
    ],
    'select' => [
        'actions' => [
            'clear' => [
                'label' => 'Clear Selection',
            ],
            'create_option' => [
                'modal' => [
                    'actions' => [
                        'create_another' => [
                            'label' => 'Create & Create Another',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'text_input' => [
        'actions' => [
            'hide_password' => [
                'label' => 'Hide Password',
            ],
            'show_password' => [
                'label' => 'Show Password',
            ],
        ],
    ],
];
