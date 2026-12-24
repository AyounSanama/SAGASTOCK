<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Décision du porteur (22/12/2026) : l'Admin Projet valide (ou refuse) les
 * inventaires des FOSA de son projet, comme le dit le document 04
 * (« Inventaires : Validation projet »).
 *
 * Avant : personne ne pouvait le faire (la Coordination avait le droit mais
 * pas l'écran en V1), et un inventaire soumis gelait le stock pour toujours.
 */
return new class extends Migration
{
    /** Les droits donnés à l'Admin Projet. */
    private const RIGHTS = ['inventories.view', 'inventories.validate'];

    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'project_admin')->value('id');
        if (! $roleId) {
            return;
        }
        foreach (DB::table('permissions')->whereIn('code', self::RIGHTS)->pluck('id') as $permissionId) {
            DB::table('permission_role')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('code', 'project_admin')->value('id');
        $permissionIds = DB::table('permissions')->where('code', 'inventories.validate')->pluck('id');
        DB::table('permission_role')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->delete();
    }
};
