<?php

return [
    // Fonctions masquées en V1 (le code est conservé).
    'features' => [
        // Mode sombre : ouvert le 21/12/2026 à la demande du porteur.
        'dark_mode' => true,
        // Rôle « Formation sanitaire » (Admin Site) masqué pour la Coordination.
        'coordination_creates_site_admin' => false,
        // Validation clinique des ordonnances : prévue en V4 (C-07).
        'clinical_validation' => false,
        // Destination de sortie « Communauté » : masquée en V1 (C-08).
        'community_dispensation' => false,
        // Kits : masqués le 26/12/2026 à la demande du porteur. Rien n'est effacé.
        // Mettre « true » pour les revoir.
        'kits' => false,
    ],
    'navigation' => [
        // « reports » : rapports ouverts à l'Admin Projet et à la Coordination,
        // chacun pour ses FOSA seulement (décision du porteur, 23/12/2026).
        // « analyses » : le stock de ses FOSA, comme l'Admin Projet (lot A1, 25/12/2026).
        // « inventories » : elle peut aussi valider les inventaires (porteur, 24/12/2026).
        'coordination_admin' => ['dashboard', 'missions', 'projects', 'standard-lists', 'inventories', 'analyses', 'reports', 'profile'],
        // « inventories » : l'Admin Projet valide les inventaires de ses FOSA
        // (décision du porteur, 22/12/2026, document 04 « Validation projet »).
        'project_admin' => ['dashboard', 'projects', 'facilities', 'users', 'standard-lists', 'inventories', 'analyses', 'reports', 'profile'],
    ],
    // Entrées affichées dans le menu latéral (les autres restent accessibles
    // par onglets ; le manifeste mobile les conserve pour la navigation).
    'menu' => [
        'project_admin' => ['dashboard', 'projects', 'standard-lists', 'inventories', 'analyses', 'reports', 'profile'],
    ],
    'web_paths' => [
        'coordination_admin' => ['dashboard', 'missions', 'coordination', 'projects', 'funding', 'standard-lists', 'inventories', 'analyses', 'reports', 'suggestions', 'profile'],
        'project_admin' => ['dashboard', 'projects', 'health-facilities', 'users', 'standard-lists', 'inventories', 'analyses', 'reports', 'suggestions', 'profile'],
    ],
    // Adresses Web plus longues, permises en plus de la liste « web_paths ».
    'web_patterns' => [
        'coordination_admin' => [
            // Créer, modifier et archiver les bailleurs et les programmes.
            '#^organizations/[^/]+/(?:donors|programs)(?:/|$)#',
            // Lire, valider ou refuser les inventaires de ses FOSA (porteur, 24/12/2026).
            '#^organizations/[^/]+/inventories(?:/[^/]+/(?:validate|export))?$#',
        ],
        'project_admin' => [
            // Déclarer et modifier les FOSA de son projet.
            '#^organizations/[^/]+/facilities(?:/|$)#',
            // Lire, valider ou refuser les inventaires de ses FOSA (22/12/2026).
            '#^organizations/[^/]+/inventories(?:/[^/]+/(?:validate|export))?$#',
        ],
    ],
    'api_patterns' => [
        'coordination_admin' => [
            // L'état de la liste de chaque projet : lecture seule, écran « Listes » du téléphone.
            '#^api/v1/standard-lists$#',
            // La cloche des messages et les réglages lus par le téléphone.
            '#^api/v1/(?:notifications|configuration/effective|suggestions)(?:/|$)#',
            '#^api/v1/(?:auth|me|profile|navigation|dashboard)(?:/|$)#',
            '#^api/v1/organizations/?$#',
            '#^api/v1/organizations/[^/]+/?$#',
            '#^api/v1/organizations/[^/]+/missions(?:/|$)#',
            '#^api/v1/missions(?:/|$)#',
            '#^api/v1/coordination(?:/|$)#',
            '#^api/v1/projects(?:/|$)#',
            '#^api/v1/organizations/[^/]+/projects(?:/|$)#',
            '#^api/v1/organizations/[^/]+/projects-setup(?:/|$)#',
            '#^api/v1/organizations/[^/]+/(?:donors|programs)(?:/|$)#',
            '#^api/v1/organizations/[^/]+/projects/[^/]+/(?:funding|donors|programs)(?:/|$)#',
            '#^api/v1/organizations/[^/]+/catalog/(?:lists|references|products)(?:/|$)#',
            // Lire, valider ou refuser les inventaires de ses FOSA (porteur, 24/12/2026).
            '#^api/v1/organizations/[^/]+/inventories(?:/[^/]+/(?:validate|export))?/?$#',
            // Les analyses du stock de ses FOSA (lot A5, 25/12/2026).
            '#^api/v1/stock-analysis/?$#',
            // Lire et télécharger les rapports de ses FOSA (décision du porteur, 23/12/2026).
            '#^api/v1/organizations/[^/]+/reports(?:/export)?/?$#',
        ],
        'project_admin' => [
            // L'état de la liste de chaque projet : lecture seule, écran « Listes » du téléphone.
            '#^api/v1/standard-lists$#',
            // La cloche des messages et les réglages lus par le téléphone.
            '#^api/v1/(?:notifications|configuration/effective|suggestions)(?:/|$)#',
            '#^api/v1/(?:auth|me|profile|navigation|dashboard)(?:/|$)#',
            '#^api/v1/organizations/?$#',
            '#^api/v1/organizations/[^/]+/?$#',
            '#^api/v1/projects(?:/|$)#',
            '#^api/v1/organizations/[^/]+/projects(?:/|$)#',
            '#^api/v1/organizations/[^/]+/catalog/(?:lists|references|products)(?:/|$)#',
            '#^api/v1/organizations/[^/]+/structures(?:/|$)#',
            '#^api/v1/organizations/[^/]+/facilities(?:/|$)#',
            '#^api/v1/(?:users|users-archived|assignable-roles|roles)(?:/|$)#',
            // Lire, valider ou refuser les inventaires de ses FOSA (22/12/2026).
            '#^api/v1/organizations/[^/]+/inventories(?:/[^/]+/(?:validate|export))?/?$#',
            // Les analyses du stock de ses FOSA (lot A5, 25/12/2026).
            '#^api/v1/stock-analysis/?$#',
            // Lire et télécharger les rapports de ses FOSA (décision du porteur, 23/12/2026).
            '#^api/v1/organizations/[^/]+/reports(?:/export)?/?$#',
        ],
    ],
];
