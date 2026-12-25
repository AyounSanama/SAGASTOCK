<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lot A6 (25/12/2026) : d'où viennent les boîtes, « ONG / Bailleur ».
 * Le même numéro de lot donné par deux bailleurs fait deux lignes de stock.
 */
return new class extends Migration
{
    /** Ajoute la liste des origines, et l'origine de chaque lot. */
    public function up(): void
    {
        Schema::create('stock_origins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('ngo_name', 190);
            $table->foreignUuid('donor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('donor_name', 190);
            $table->timestamps();
        });
        // Pas de lien strict ici : SQLite devrait refaire toute la table des lots.
        Schema::table('batches', function (Blueprint $table) {
            $table->uuid('origin_id')->nullable()->index();
            $table->dropUnique(['organization_id', 'product_id', 'batch_number']);
        });
        // « Pas d'origine » compte comme une seule origine : pas de double possible.
        DB::statement("create unique index batches_number_origin_unique on batches (organization_id, product_id, batch_number, coalesce(origin_id, ''))");
    }

    /** Enlève les origines. Refusé tout seul si un numéro existe déjà deux fois. */
    public function down(): void
    {
        DB::statement('drop index batches_number_origin_unique');
        Schema::table('batches', function (Blueprint $table) {
            $table->unique(['organization_id', 'product_id', 'batch_number']);
            $table->dropIndex(['origin_id']);
            $table->dropColumn('origin_id');
        });
        Schema::dropIfExists('stock_origins');
    }
};
