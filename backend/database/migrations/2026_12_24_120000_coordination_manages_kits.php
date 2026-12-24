<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Décision du porteur (24/12/2026) : la Coordination gère les kits.
 * C'est un droit à part : il n'ouvre ni les fournisseurs, ni les référentiels.
 */
return new class extends Migration
{
    /** Crée le droit et le donne. Sur une base neuve, c'est le seeder qui le fait. */
    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'coordination_admin')->value('id');
        if (! $roleId) {
            return;
        }
        DB::table('permissions')->insertOrIgnore(['code' => 'kits.manage', 'name' => 'Gérer les kits', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->updateOrInsert(['role_id' => $roleId, 'permission_id' => DB::table('permissions')->where('code', 'kits.manage')->value('id')]);
    }

    /** Enlève le droit (à tous les rôles). */
    public function down(): void
    {
        DB::table('permissions')->where('code', 'kits.manage')->delete();
    }
};
