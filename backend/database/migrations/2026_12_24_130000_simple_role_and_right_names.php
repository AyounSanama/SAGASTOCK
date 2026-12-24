<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lot V6 (24/12/2026) : des noms simples et bien écrits.
 * On change seulement les noms affichés. Les codes et les droits restent les mêmes.
 */
return new class extends Migration
{
    /** Le nouveau nom de chaque rôle. */
    private const ROLES = ['site_admin' => 'Admin FOSA', 'site_user' => 'Agent FOSA'];

    /** Le nouveau nom de chaque droit. */
    private const RIGHTS = [
        'users.create_site_admin' => 'Créer un Admin FOSA',
        'users.update_site_admin' => 'Modifier un Admin FOSA',
        'users.suspend_site_admin' => 'Suspendre ou réactiver un Admin FOSA',
        'health_facilities.manage' => 'Gérer les formations sanitaires',
        'dispensing_sites.manage' => 'Gérer les sites de dispensation',
        'receipts.view' => 'Consulter les réceptions',
        'orders.prepare' => 'Préparer les commandes',
        'project_settings.view' => 'Consulter les paramètres du projet',
        'site_settings.view' => 'Consulter les paramètres du site',
    ];

    /** Écrit les nouveaux noms. */
    public function up(): void
    {
        foreach (self::ROLES as $code => $name) {
            DB::table('roles')->where('code', $code)->update(['name' => $name]);
        }
        foreach (self::RIGHTS as $code => $name) {
            DB::table('permissions')->where('code', $code)->update(['name' => $name]);
        }
    }

    /** Remet les anciens noms des rôles. Les accents, eux, restent justes. */
    public function down(): void
    {
        DB::table('roles')->where('code', 'site_admin')->update(['name' => 'Admin Site de Dispensation']);
        DB::table('roles')->where('code', 'site_user')->update(['name' => 'Utilisateur du Site']);
    }
};
