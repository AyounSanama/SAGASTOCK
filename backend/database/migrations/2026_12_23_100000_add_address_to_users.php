<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajoute l'adresse d'une personne, facultative (lot F2, 23/12/2026). Rien n'est effacé. */
return new class extends Migration
{
    /** Ajoute la case « adresse ». */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('address', 255)->nullable()->after('phone');
        });
    }

    /** Retire la case « adresse ». */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('address');
        });
    }
};
