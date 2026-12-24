<?php

namespace App\Support;

use App\Services\GovernanceService;

/**
 * La liste des boutons de droits : qui règle quoi, et pour qui.
 * Un droit absent d'ici ne peut être ni donné ni coupé avec un bouton.
 * Les kits n'y sont pas : la Coordination les a d'office (porteur, 24/12/2026).
 */
final class DelegableRights
{
    /**
     * Une ligne par endroit : le chef qui règle, le rôle réglé, et les boutons.
     * Chaque bouton : son nom, puis les droits techniques qu'il allume ou éteint.
     */
    private const LEVELS = [
        'mission' => [
            'by' => GovernanceService::SAGO_ADMIN,
            'for' => GovernanceService::COORDINATION_ADMIN,
            'rights' => [
                'products' => ['Gérer les produits', ['products.manage']],
                'standard_lists' => ['Gérer les listes standards et la configuration médicale', ['standard_lists.manage']],
                'projects' => ['Gérer les projets', ['projects.manage']],
                'funding' => ['Gérer les bailleurs et programmes', ['funding.manage']],
                'accounts' => ['Gérer les comptes', ['users.manage']],
                'reports_export' => ['Télécharger les rapports', ['reports.export']],
            ],
        ],
        'project' => [
            'by' => GovernanceService::COORDINATION_ADMIN,
            'for' => GovernanceService::PROJECT_ADMIN,
            'rights' => [
                'facilities' => ['Gérer les FOSA', ['health_facilities.manage', 'dispensing_sites.manage']],
                'accounts' => ['Gérer les comptes des FOSA', ['users.create_site_admin', 'users.update_site_admin', 'users.suspend_site_admin']],
                'inventories' => ['Valider les inventaires', ['inventories.validate']],
                'reports_export' => ['Télécharger les rapports', ['reports.export']],
            ],
        ],
        'site' => [
            'by' => GovernanceService::PROJECT_ADMIN,
            'for' => GovernanceService::SITE_ADMIN,
            'rights' => [
                'batches' => ['Gérer les lots', ['batches.manage']],
                'stocks' => ['Enregistrer les mouvements de stock', ['stocks.manage']],
                'quarantine' => ['Corriger le stock et mettre en quarantaine', ['stocks.adjust']],
                'receipts' => ['Enregistrer les entrées en stock', ['receipts.manage']],
                'dispensations' => ['Dispenser les médicaments', ['dispensations.manage', 'dispensing.manage', 'prescriptions.manage']],
                'patients' => ['Gérer les patients', ['patients.manage']],
                'inventories' => ['Faire les inventaires', ['inventories.manage']],
                'orders' => ['Préparer les commandes', ['orders.manage', 'orders.prepare']],
                'reports_export' => ['Télécharger les rapports', ['reports.export_local']],
            ],
        ],
        'user' => [
            'by' => GovernanceService::SITE_ADMIN,
            'for' => GovernanceService::SITE_USER,
            'rights' => [
                'dispensations' => ['Dispenser les médicaments', ['dispensations.manage']],
                'prescriptions' => ['Enregistrer les ordonnances', ['prescriptions.manage']],
                'receipts' => ['Enregistrer les entrées en stock', ['receipts.manage']],
                'inventories' => ['Faire les inventaires', ['inventories.manage']],
                'orders' => ['Préparer les commandes', ['orders.manage']],
                'stocks' => ['Enregistrer les mouvements de stock', ['stocks.manage']],
            ],
        ],
    ];

    /** Ce qu'il faut savoir avant d'éteindre certains boutons. */
    private const WARNINGS = [
        'project.inventories' => 'Attention : seule votre Coordination pourra encore valider les inventaires de ce projet.',
    ];

    /** L'avertissement à montrer avant d'éteindre ce bouton, s'il y en a un. */
    public static function warning(string $scopeType, string $key): ?string
    {
        return self::WARNINGS["$scopeType.$key"] ?? null;
    }

    /** Cet endroit a-t-il des boutons ? */
    public static function has(string $scopeType, string $key): bool
    {
        return isset(self::LEVELS[$scopeType]['rights'][$key]);
    }

    /** Le rôle du chef qui règle cet endroit. */
    public static function manager(string $scopeType): string
    {
        return self::LEVELS[$scopeType]['by'];
    }

    /** Le rôle qui est réglé. */
    public static function target(string $scopeType): string
    {
        return self::LEVELS[$scopeType]['for'];
    }

    /** Les boutons de cet endroit : clé => nom. */
    public static function labels(string $scopeType): array
    {
        return array_map(fn (array $right): string => $right[0], self::LEVELS[$scopeType]['rights']);
    }

    /** Les droits techniques d'un bouton. Un bouton inconnu n'en a aucun. */
    public static function codes(string $scopeType, string $key): array
    {
        return self::LEVELS[$scopeType]['rights'][$key][1] ?? [];
    }
}
