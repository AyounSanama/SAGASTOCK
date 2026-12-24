<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les boutons « activer / désactiver » des droits (porteur, 24/12/2026).
 * Table vide = tout marche comme avant. Une ligne = quelqu'un a touché à un bouton.
 */
return new class extends Migration
{
    /** Crée la table. */
    public function up(): void
    {
        Schema::create('delegated_rights', function (Blueprint $table) {
            $table->id();
            // Pour qui : une Coordination, un projet, une FOSA (son site), ou un seul Agent.
            $table->string('scope_type', 20);
            $table->string('scope_id', 36);
            // Quel bouton (voir App\Support\DelegableRights).
            $table->string('right_key', 40);
            $table->boolean('enabled');
            // Qui a touché en dernier, et quand.
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->unique(['scope_type', 'scope_id', 'right_key']);
        });
    }

    /** Enlève la table. */
    public function down(): void
    {
        Schema::dropIfExists('delegated_rights');
    }
};
