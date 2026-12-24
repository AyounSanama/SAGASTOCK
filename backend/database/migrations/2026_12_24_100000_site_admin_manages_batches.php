<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Décision du porteur (24/12/2026) : l'Admin FOSA gère les lots et corrige
 * son stock (compenser, quarantaine), comme le dit le document 04
 * (« Réceptions/lots/stocks : G » pour l'Admin Site).
 *
 * Avant : aucun rôle n'avait ces deux droits.
 */
return new class extends Migration
{
    /** Les droits donnés à l'Admin FOSA. */
    private const RIGHTS = ['batches.manage', 'stocks.adjust'];

    /** Donne les droits. Sur une base neuve, c'est le seeder qui le fait. */
    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'site_admin')->value('id');
        if (! $roleId) {
            return;
        }
        foreach (DB::table('permissions')->whereIn('code', self::RIGHTS)->pluck('id') as $permissionId) {
            DB::table('permission_role')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    /** Reprend les droits. */
    public function down(): void
    {
        $roleId = DB::table('roles')->where('code', 'site_admin')->value('id');
        $permissionIds = DB::table('permissions')->whereIn('code', self::RIGHTS)->pluck('id');
        DB::table('permission_role')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->delete();
    }
};
