<?php

/*
 * Lines the package does not have in this language yet: without them they would show in the shop's
 * fallback language. Only the missing lines are here; Laravel lays this file over the package's.
 */

return [
    'skip_to_content' => [
        'label' => 'Aller au contenu',
    ],
    'actions' => [
        'open_database_notifications' => [
            'label_with_unread_count' => '{1} Notifications, :count notification non lue|[2,*] Notifications, :count notifications non lues',
        ],
        'theme_switcher' => [
            'label' => 'Thème',
        ],
    ],
    'navigation' => [
        'label' => 'Navigation latérale',
    ],
    'topbar' => [
        'label' => 'Barre supérieure',
    ],
    'tenant_menu' => [
        'search_field' => [
            'label' => 'Recherche d’espace',
            'placeholder' => 'Rechercher',
        ],
    ],
];
