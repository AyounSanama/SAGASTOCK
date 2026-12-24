<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Donne à la Coordination la gestion de son organisation.
return new class extends Migration
{
    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'coordination_admin')->value('id');
        $permissionId = DB::table('permissions')->where('code', 'organizations.manage')->value('id');
        if ($roleId && $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void {}
};
