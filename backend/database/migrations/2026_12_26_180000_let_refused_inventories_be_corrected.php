<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un inventaire refusé se corrige : on garde chaque comptage refusé, et on note les lignes à recompter. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_lines', fn (Blueprint $table) => $table->boolean('needs_recount')->default(false));
        Schema::create('inventory_refusals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inventory_id')->constrained()->cascadeOnDelete();
            $table->text('reason')->nullable();
            $table->foreignId('refused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refused_at')->nullable();
            // La copie du comptage refusé : elle ne change plus jamais.
            $table->json('lines');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_refusals');
        Schema::table('inventory_lines', fn (Blueprint $table) => $table->dropColumn('needs_recount'));
    }
};
