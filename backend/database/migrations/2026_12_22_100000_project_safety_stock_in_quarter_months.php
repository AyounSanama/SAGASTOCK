<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Décision D-06 du porteur : le stock de sécurité vaut 0,25 / 0,5 / 0,75 / 1 /
 * 1,5 ou 2 mois, pour les FOSA ET pour les projets. La colonne du projet
 * n'acceptait que des mois entiers : elle accepte maintenant les décimales.
 * Les valeurs déjà saisies sont gardées telles quelles.
 */
return new class extends Migration
{
    /** Passe la colonne en nombre à virgule (comme pour les FOSA). */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('safety_stock_months', 4, 2)->nullable()->change();
        });
        Schema::table('project_supply_settings_history', function (Blueprint $table) {
            $table->decimal('safety_stock_months', 4, 2)->nullable()->change();
        });
    }

    /** Revient aux mois entiers. */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedSmallInteger('safety_stock_months')->nullable()->change();
        });
        Schema::table('project_supply_settings_history', function (Blueprint $table) {
            $table->unsignedSmallInteger('safety_stock_months')->nullable()->change();
        });
    }
};
