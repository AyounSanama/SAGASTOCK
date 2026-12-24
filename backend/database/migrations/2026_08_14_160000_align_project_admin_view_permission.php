<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Donne à l'Admin Projet le droit de voir son projet.
return new class extends Migration {
    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'project_admin')->value('id');
        $permissionId = DB::table('permissions')->where('code', 'projects.view')->value('id');
        if ($roleId && $permissionId) DB::table('permission_role')->updateOrInsert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
        ]);
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('code', 'project_admin')->value('id');
        $permissionId = DB::table('permissions')->where('code', 'projects.view')->value('id');
        if ($roleId && $permissionId) DB::table('permission_role')->where([
            'role_id' => $roleId, 'permission_id' => $permissionId,
        ])->delete();
    }
};
