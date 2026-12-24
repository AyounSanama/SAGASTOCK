<?php

namespace App\Support;

/**
 * Les petites aides pour écrire les choses à l'écran en français,
 * comme sur le téléphone (mêmes mots, mêmes nombres).
 */
class Display
{
    /** Le nom français de chaque état d'un inventaire. */
    public const INVENTORY_STATUSES = [
        'draft' => 'Brouillon',
        'counting' => 'Comptage en cours',
        'submitted' => 'Soumis',
        'validated' => 'Validé',
        'approved' => 'Approuvé',
        'rejected' => 'Refusé',
        'cancelled' => 'Annulé',
    ];

    /** Le nom français de chaque état d'un lot. */
    public const BATCH_STATUSES = [
        'available' => 'Disponible',
        'quarantine' => 'Quarantaine',
        'expired' => 'Périmé',
        'destroyed' => 'Détruit',
        'archived' => 'Archivé',
    ];

    /** Le nom français de chaque état d'une dispensation. */
    public const DISPENSATION_STATUSES = [
        'validated' => 'Délivrée',
        'partial' => 'Partielle',
        'stockout' => 'Rupture',
        'returned' => 'Retournée',
        'partially_returned' => 'Retour partiel',
    ];

    /** Le nom français de chaque destination d'une dispensation. */
    public const DESTINATIONS = [
        'patient' => 'Patient',
        'hospital_service' => 'Service hospitalier',
        'community' => 'Communauté',
        'other' => 'Autre',
    ];

    /** Le nom français de chaque type de produit. */
    public const PRODUCT_TYPES = [
        'medicine' => 'Médicament',
        'consumable' => 'Consommable',
        'device' => 'Dispositif',
        'reagent' => 'Réactif',
        'program_input' => 'Intrant de programme',
        'other' => 'Autre',
    ];

    /** Le nom français de chaque état d'une version de liste. */
    public const VERSION_STATUSES = [
        'draft' => 'Brouillon',
        'published' => 'Publiée',
        'superseded' => 'Remplacée',
        'archived' => 'Archivée',
    ];

    /**
     * Écrit une quantité sans zéros inutiles, à la française :
     * « 100.0000 » devient « 100 », « 2.5000 » devient « 2,5 ».
     * Rien (ou pas un nombre) devient « — ».
     */
    public static function quantity(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '—';
        }

        $text = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        // « -0 » n'a pas de sens : on écrit « 0 ».
        if ($text === '-0') {
            $text = '0';
        }

        // Une espace tous les trois chiffres : « 12 500 » (choix du porteur,
        // 22/12/2026). Insécable, pour ne jamais couper le nombre en deux lignes.
        [$whole, $decimals] = array_pad(explode('.', $text), 2, null);
        $whole = preg_replace('/(\d)(?=(\d{3})+$)/', "\$1".self::THOUSANDS, $whole);

        return $decimals === null ? $whole : $whole.','.$decimals;
    }

    /** L'espace des milliers : insécable, comme sur le téléphone. */
    public const THOUSANDS = "\u{00A0}";

    /** Un nombre avec un nombre fixe de chiffres après la virgule : « 12 500,00 ». */
    public static function number(mixed $value, int $decimals = 0): string
    {
        return is_numeric($value) ? number_format((float) $value, $decimals, ',', self::THOUSANDS) : '—';
    }

    /** Le nom français de l'état d'un inventaire (jamais le code anglais). */
    public static function inventoryStatus(?string $status): string
    {
        return self::label(self::INVENTORY_STATUSES, $status);
    }

    /** Le nom français de l'état d'un lot. */
    public static function batchStatus(?string $status): string
    {
        return self::label(self::BATCH_STATUSES, $status);
    }

    /** Le nom français de l'état d'une dispensation. */
    public static function dispensationStatus(?string $status): string
    {
        return self::label(self::DISPENSATION_STATUSES, $status);
    }

    /** Le nom français d'une destination de dispensation. */
    public static function destination(?string $type): string
    {
        return self::label(self::DESTINATIONS, $type);
    }

    /** Le nom français d'un type de produit. */
    public static function productType(?string $type): string
    {
        return self::label(self::PRODUCT_TYPES, $type);
    }

    /** Le nom français de l'état d'une version de liste. */
    public static function versionStatus(?string $status): string
    {
        return self::label(self::VERSION_STATUSES, $status);
    }

    /**
     * Cherche le mot français dans la liste. Si on ne le connaît pas,
     * on enlève au moins les « _ » pour que ce soit lisible.
     */
    private static function label(array $labels, ?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        return $labels[$code] ?? ucfirst(str_replace('_', ' ', $code));
    }
}
