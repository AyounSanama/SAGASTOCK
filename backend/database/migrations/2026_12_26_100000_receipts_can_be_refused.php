<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lot E5 (25/12/2026) : une réception peut être refusée. On garde qui, quand et pourquoi. */
return new class extends Migration
{
    /** Ajoute les trois cases du refus. */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            // Pas de lien strict ici : SQLite devrait refaire toute la table.
            $table->unsignedBigInteger('refused_by')->nullable();
            $table->timestamp('refused_at')->nullable();
            $table->text('refusal_reason')->nullable();
        });
    }

    /** Enlève les trois cases. */
    public function down(): void
    {
        Schema::table('receipts', fn (Blueprint $table) => $table->dropColumn(['refused_by', 'refused_at', 'refusal_reason']));
    }
};
