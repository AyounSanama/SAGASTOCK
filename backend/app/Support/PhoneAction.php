<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Dit en mots simples ce que le téléphone a envoyé : « Création — Réception ».
 * On lit l'adresse de l'envoi. Les mots sont les mêmes que sur le téléphone.
 */
class PhoneAction
{
    /** Le dernier mot de l'adresse dit souvent ce qu'on fait. */
    private const VERBS = [
        'validate' => 'Validation', 'refuse' => 'Refus', 'suspend' => 'Suspension', 'reactivate' => 'Réactivation',
        'unlock' => 'Déblocage', 'publish' => 'Mise en service', 'submit' => 'Envoi pour validation',
        'start' => 'Démarrage', 'count' => 'Comptage', 'return' => 'Retour', 'decision' => 'Décision',
        'prepare' => 'Préparation', 'release' => 'Libération', 'compensate' => 'Annulation',
        'dispatch' => 'Expédition', 'receive' => 'Arrivée', 'restore' => 'Restauration', 'reset-password' => 'Nouveau mot de passe',
    ];

    /** De quoi on parle. */
    private const THINGS = [
        'users' => 'Compte', 'projects' => 'Projet', 'facilities' => 'Formation sanitaire', 'sites' => 'Point de dispensation',
        'departments' => 'Service', 'pharmacies' => 'Pharmacie', 'missions' => 'Coordination', 'donors' => 'Bailleur', 'programs' => 'Programme',
        'products' => 'Produit', 'batches' => 'Lot', 'kits' => 'Kit', 'lists' => 'Liste standard', 'suppliers' => 'Fournisseur', 'references' => 'Référence',
        'receipts' => 'Réception', 'inventories' => 'Inventaire', 'orders' => 'Commande',
        'dispensations' => 'Dispensation', 'prescriptions' => 'Ordonnance', 'patients' => 'Patient',
        'movements' => 'Stock', 'holds' => 'Quarantaine', 'transfers' => 'Transfert', 'rights' => 'Droit',
    ];

    /** Le titre de l'envoi. */
    public static function title(string $method, string $path): string
    {
        $parts = collect(explode('/', trim($path, '/')));
        $verb = self::VERBS[$parts->last()] ?? match (strtoupper($method)) {
            'POST' => 'Création',
            'PUT', 'PATCH' => 'Modification',
            'DELETE' => 'Archivage',
            default => 'Changement',
        };
        // Le dernier nom connu : « …/facilities/12/sites » parle d'un point de dispensation.
        $thing = $parts->reverse()->map(fn (string $part) => self::THINGS[$part] ?? null)->first(fn (?string $name) => $name !== null);

        return $thing ? "$verb — $thing" : $verb;
    }

    /** Les réglages personnels (langue, cloche…) ne sont pas du travail : on ne les montre pas. */
    public static function isPersonal(string $path): bool
    {
        return Str::startsWith(ltrim($path, '/'), ['api/v1/auth/', 'api/v1/notifications/', 'api/v1/profile/', 'api/v1/configuration/']);
    }
}
