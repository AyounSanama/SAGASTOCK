<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Les produits sont gérés par la Coordination, et chaque organisation a ses propres codes-barres. */
return new class extends Migration
{
    public function up(): void
    {
        $this->moveRight('project_admin', 'coordination_admin');
        // Avant : un code-barres pris par une ONG était interdit à toutes les autres.
        Schema::table('product_codes', function (Blueprint $table): void {
            $table->dropUnique(['code_type', 'value']);
            $table->unique(['product_id', 'code_type', 'value']);
            $table->index(['code_type', 'value']);
        });
    }

    public function down(): void
    {
        Schema::table('product_codes', function (Blueprint $table): void {
            $table->dropIndex(['code_type', 'value']);
            $table->dropUnique(['product_id', 'code_type', 'value']);
            $table->unique(['code_type', 'value']);
        });
        $this->moveRight('coordination_admin', 'project_admin');
    }

    /** Retire le droit « gérer les produits » à un rôle et le donne à l'autre. */
    private function moveRight(string $from, string $to): void
    {
        $permission = DB::table('permissions')->where('code', 'products.manage')->value('id');
        $roles = DB::table('roles')->whereIn('code', [$from, $to])->pluck('id', 'code');
        if (! $permission) {
            return;
        }
        if ($roles->has($from)) {
            DB::table('permission_role')->where('permission_id', $permission)->where('role_id', $roles[$from])->delete();
        }
        if ($roles->has($to)) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roles[$to]]);
        }
    }
};
